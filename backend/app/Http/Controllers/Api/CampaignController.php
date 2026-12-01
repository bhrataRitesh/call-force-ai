<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessCampaignJob;
use App\Models\Agent;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CampaignController extends Controller
{
    private const E164_REGEX = '/^\+[1-9]\d{6,14}$/';

    public function index(Request $request): JsonResponse
    {
        $query = Campaign::query()
            ->with(['organization:id,name,slug', 'agent:id,name'])
            ->orderByDesc('id');

        if ($orgId = $request->integer('organization_id')) {
            $query->where('organization_id', $orgId);
        }

        if ($agentId = $request->integer('agent_id')) {
            $query->where('agent_id', $agentId);
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($dateFrom = $request->string('date_from')->toString()) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo = $request->string('date_to')->toString()) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return response()->json($query->paginate($perPage));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'organization_id' => ['required', 'exists:organizations,id'],
            'agent_id' => ['required', 'exists:agents,id'],
            'name' => ['required', 'string', 'max:255'],
            'outbound_number' => ['required', 'string', 'regex:' . self::E164_REGEX],
            'contacts_file' => ['nullable', 'file', 'mimes:csv,txt'],
            'contacts' => ['nullable', 'array'],
        ]);

        $agent = Agent::where('id', $data['agent_id'])
            ->where('organization_id', $data['organization_id'])
            ->first();

        if (! $agent) {
            return response()->json([
                'message' => 'Selected agent does not belong to the specified organization.',
            ], 422);
        }

        // Guard 1: One active campaign per agent
        $hasActiveForAgent = Campaign::where('agent_id', $agent->id)
            ->whereIn('status', Campaign::ACTIVE_STATUSES)
            ->exists();

        if ($hasActiveForAgent) {
            return response()->json([
                'message' => 'This agent already has an active (running or paused) campaign.',
            ], 422);
        }

        $rawContacts = $this->extractContacts($request);
        if (empty($rawContacts)) {
            return response()->json([
                'message' => 'Please provide at least one contact via CSV file or contacts array.',
            ], 422);
        }

        $maxCap = (int) config('callforce.max_campaign_contacts', 500);
        if (count($rawContacts) > $maxCap) {
            return response()->json([
                'message' => "Contact list exceeds maximum allowed size of {$maxCap} contacts.",
            ], 422);
        }

        $invalidRows = [];
        $seenPhones = [];
        $dedupedContacts = [];
        $duplicatesRemoved = 0;

        foreach ($rawContacts as $idx => $row) {
            $phone = trim((string) ($row['phone'] ?? ''));
            if (! preg_match(self::E164_REGEX, $phone)) {
                $invalidRows[] = [
                    'row' => $idx + 1,
                    'phone' => $phone,
                    'reason' => 'Invalid E.164 phone number format (expected +1234567890).',
                ];
                continue;
            }

            if (isset($seenPhones[$phone])) {
                $duplicatesRemoved++;
                continue;
            }
            $seenPhones[$phone] = true;

            $customFields = $row['custom_fields'] ?? [];
            if (! is_array($customFields)) {
                $customFields = [];
            }
            foreach ($row as $k => $v) {
                if (! in_array($k, ['phone', 'name', 'context', 'custom_fields'], true)) {
                    $customFields[$k] = $v;
                }
            }

            $dedupedContacts[] = [
                'phone' => $phone,
                'name' => isset($row['name']) ? trim((string) $row['name']) : null,
                'context' => isset($row['context']) ? trim((string) $row['context']) : null,
                'custom_fields' => ! empty($customFields) ? $customFields : null,
            ];
        }

        if (! empty($invalidRows)) {
            return response()->json([
                'message' => 'One or more contacts have invalid E.164 phone numbers.',
                'invalid_rows' => $invalidRows,
            ], 422);
        }

        // Guard 2: Cross-campaign number conflict for same organization
        $phones = array_column($dedupedContacts, 'phone');
        $conflictingPhones = CampaignContact::where('organization_id', $data['organization_id'])
            ->whereIn('phone', $phones)
            ->whereIn('status', CampaignContact::ACTIVE_CONTACT_STATUSES)
            ->whereHas('campaign', fn ($q) => $q->whereIn('status', Campaign::ACTIVE_STATUSES))
            ->pluck('phone')
            ->unique()
            ->values()
            ->all();

        if (! empty($conflictingPhones)) {
            return response()->json([
                'message' => 'Some phone numbers are already active in another campaign for this organization.',
                'conflicting_phones' => $conflictingPhones,
            ], 422);
        }

        $campaign = DB::transaction(function () use ($data, $dedupedContacts) {
            $campaign = Campaign::create([
                'organization_id' => $data['organization_id'],
                'agent_id' => $data['agent_id'],
                'name' => $data['name'],
                'outbound_number' => $data['outbound_number'],
                'status' => 'running',
                'total_contacts' => count($dedupedContacts),
                'started_at' => now(),
            ]);

            $now = now();
            $insertRows = array_map(fn ($c) => [
                'campaign_id' => $campaign->id,
                'organization_id' => $campaign->organization_id,
                'phone' => $c['phone'],
                'name' => $c['name'],
                'context' => $c['context'],
                'custom_fields' => $c['custom_fields'] ? json_encode($c['custom_fields']) : null,
                'status' => 'pending',
                'attempts' => 0,
                'duration_seconds' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ], $dedupedContacts);

            foreach (array_chunk($insertRows, 250) as $chunk) {
                CampaignContact::insert($chunk);
            }

            return $campaign;
        });

        AuditLogService::record('campaign.created', $campaign, null, [
            'name' => $campaign->name,
            'total_contacts' => $campaign->total_contacts,
            'duplicates_removed' => $duplicatesRemoved,
        ]);

        ProcessCampaignJob::dispatch($campaign->id);

        return response()->json([
            'campaign' => $campaign->load(['organization:id,name,slug', 'agent:id,name']),
            'duplicates_removed' => $duplicatesRemoved,
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $campaign = Campaign::with(['organization:id,name,slug,max_concurrent_calls', 'agent:id,name,phone_number'])
            ->findOrFail($id);

        $statusCounts = CampaignContact::where('campaign_id', $campaign->id)
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        $contacts = CampaignContact::where('campaign_id', $campaign->id)
            ->orderBy('id')
            ->paginate($request->integer('per_page', 25));

        return response()->json([
            'campaign' => $campaign,
            'status_counts' => $statusCounts,
            'contacts' => $contacts,
        ]);
    }

    public function pause(int $id): JsonResponse
    {
        $campaign = Campaign::findOrFail($id);

        if ($campaign->status !== 'running') {
            return response()->json(['message' => 'Only running campaigns can be paused.'], 422);
        }

        $campaign->update(['status' => 'paused']);
        AuditLogService::record('campaign.paused', $campaign, ['status' => 'running'], ['status' => 'paused']);

        return response()->json(['campaign' => $campaign]);
    }

    public function resume(int $id): JsonResponse
    {
        $campaign = Campaign::findOrFail($id);

        if ($campaign->status !== 'paused') {
            return response()->json(['message' => 'Only paused campaigns can be resumed.'], 422);
        }

        $otherActive = Campaign::where('agent_id', $campaign->agent_id)
            ->where('id', '!=', $campaign->id)
            ->whereIn('status', Campaign::ACTIVE_STATUSES)
            ->exists();

        if ($otherActive) {
            return response()->json(['message' => 'Agent already has another active campaign.'], 422);
        }

        $campaign->update(['status' => 'running']);
        AuditLogService::record('campaign.resumed', $campaign, ['status' => 'paused'], ['status' => 'running']);

        ProcessCampaignJob::dispatch($campaign->id);

        return response()->json(['campaign' => $campaign]);
    }

    public function stop(int $id): JsonResponse
    {
        $campaign = Campaign::findOrFail($id);

        if (! in_array($campaign->status, ['running', 'paused'], true)) {
            return response()->json(['message' => 'Only running or paused campaigns can be stopped.'], 422);
        }

        $oldStatus = $campaign->status;

        DB::transaction(function () use ($campaign) {
            $campaign->update([
                'status' => 'stopped',
                'completed_at' => now(),
            ]);

            CampaignContact::where('campaign_id', $campaign->id)
                ->where('status', 'pending')
                ->update(['status' => 'cancelled']);
        });

        AuditLogService::record('campaign.stopped', $campaign, ['status' => $oldStatus], ['status' => 'stopped']);

        return response()->json(['campaign' => $campaign->fresh()]);
    }

    public function export(int $id): StreamedResponse
    {
        $campaign = Campaign::findOrFail($id);

        return response()->streamDownload(function () use ($campaign) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['ID', 'Phone', 'Name', 'Context', 'Status', 'Attempts', 'Duration (s)', 'Custom Fields', 'Last Attempted At']);

            CampaignContact::where('campaign_id', $campaign->id)
                ->orderBy('id')
                ->chunk(500, function ($contacts) use ($handle) {
                    foreach ($contacts as $contact) {
                        fputcsv($handle, [
                            $contact->id,
                            $contact->phone,
                            $contact->name ?? '',
                            $contact->context ?? '',
                            $contact->status,
                            $contact->attempts,
                            $contact->duration_seconds,
                            $contact->custom_fields ? json_encode($contact->custom_fields) : '',
                            $contact->last_attempted_at?->toIso8601String() ?? '',
                        ]);
                    }
                });

            fclose($handle);
        }, "campaign-{$campaign->id}-report.csv", ['Content-Type' => 'text/csv']);
    }

    private function extractContacts(Request $request): array
    {
        if ($request->hasFile('contacts_file')) {
            $file = $request->file('contacts_file');
            $handle = fopen($file->getRealPath(), 'r');
            if (! $handle) {
                return [];
            }

            $headers = fgetcsv($handle);
            if (! $headers) {
                fclose($handle);
                return [];
            }

            $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $headers);
            $rows = [];

            while (($line = fgetcsv($handle)) !== false) {
                if (count($line) === 1 && trim((string) $line[0]) === '') {
                    continue;
                }
                $assoc = [];
                foreach ($headers as $i => $key) {
                    $assoc[$key] = $line[$i] ?? '';
                }
                $rows[] = $assoc;
            }

            fclose($handle);
            return $rows;
        }

        return $request->input('contacts', []);
    }
}
