<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Campaign\StoreCampaignRequest;
use App\Http\Resources\CampaignResource;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Services\CampaignService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CampaignController extends Controller
{
    public function __construct(
        private readonly CampaignService $campaignService
    ) {
    }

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

    public function store(StoreCampaignRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $result = $this->campaignService->launch(
            organizationId: (int) $validated['organization_id'],
            agentId: (int) $validated['agent_id'],
            name: $validated['name'],
            outboundNumber: $validated['outbound_number'],
            rawContacts: $request->extractContacts(),
        );

        if ($result['error']) {
            return response()->json($result['payload'], 422);
        }

        return response()->json([
            'campaign' => new CampaignResource($result['campaign']),
            'duplicates_removed' => $result['duplicates_removed'],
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
        try {
            $campaign = $this->campaignService->pause(Campaign::findOrFail($id));

            return response()->json(['campaign' => new CampaignResource($campaign)]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function resume(int $id): JsonResponse
    {
        try {
            $campaign = $this->campaignService->resume(Campaign::findOrFail($id));

            return response()->json(['campaign' => new CampaignResource($campaign)]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function stop(int $id): JsonResponse
    {
        try {
            $campaign = $this->campaignService->stop(Campaign::findOrFail($id));

            return response()->json(['campaign' => new CampaignResource($campaign)]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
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
}
