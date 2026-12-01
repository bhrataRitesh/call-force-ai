<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrganizationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = $this->filteredQuery($request)
            ->withCount('agents')
            ->orderByDesc('id');

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return response()->json($query->paginate($perPage));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:organizations,slug'],
            'email' => ['required', 'email', 'max:255'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'wallet_balance' => ['sometimes', 'numeric', 'min:0'],
            'has_sms' => ['sometimes', 'boolean'],
            'has_call_transfer' => ['sometimes', 'boolean'],
            'has_caller_memory' => ['sometimes', 'boolean'],
            'max_concurrent_calls' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        if (empty($data['slug'])) {
            $base = Str::slug($data['name']);
            $slug = $base;
            $i = 1;
            while (Organization::withTrashed()->where('slug', $slug)->exists()) {
                $slug = "{$base}-{$i}";
                $i++;
            }
            $data['slug'] = $slug;
        }

        $org = Organization::create($data);

        AuditLogService::record('organization.created', $org, null, $org->toArray());

        return response()->json(['organization' => $org], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $org = Organization::withTrashed()
            ->withCount('agents')
            ->findOrFail($id);

        $agents = $org->agents()->orderByDesc('id')->get();

        $transactions = $org->callTransactions()
            ->with('agent:id,name')
            ->orderByDesc('id')
            ->paginate($request->integer('txn_per_page', 15), ['*'], 'txn_page');

        $purchases = $org->packagePurchases()
            ->with('creditPackage:id,name')
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        return response()->json([
            'organization' => $org,
            'agents' => $agents,
            'transactions' => $transactions,
            'purchases' => $purchases,
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $org = Organization::withTrashed()->findOrFail($id);
        $old = $org->toArray();

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'max:255', Rule::unique('organizations', 'slug')->ignore($org->id)],
            'email' => ['sometimes', 'email', 'max:255'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'has_sms' => ['sometimes', 'boolean'],
            'has_call_transfer' => ['sometimes', 'boolean'],
            'has_caller_memory' => ['sometimes', 'boolean'],
            'max_concurrent_calls' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $org->update($data);

        AuditLogService::record('organization.updated', $org, $old, $org->fresh()->toArray());

        return response()->json(['organization' => $org]);
    }

    public function toggleStatus(int $id): JsonResponse
    {
        $org = Organization::findOrFail($id);
        $oldStatus = $org->status;
        $org->status = $org->status === 'active' ? 'inactive' : 'active';
        $org->save();

        AuditLogService::record(
            'organization.status_toggled',
            $org,
            ['status' => $oldStatus],
            ['status' => $org->status]
        );

        return response()->json(['organization' => $org]);
    }

    public function destroy(int $id): JsonResponse
    {
        $org = Organization::findOrFail($id);
        $org->delete();

        AuditLogService::record('organization.deleted', $org, ['deleted_at' => null], ['deleted_at' => $org->deleted_at]);

        return response()->json(['message' => 'Organization soft-deleted.']);
    }

    public function restore(int $id): JsonResponse
    {
        $org = Organization::onlyTrashed()->findOrFail($id);
        $org->restore();

        AuditLogService::record('organization.restored', $org);

        return response()->json(['organization' => $org]);
    }

    public function bulk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate', 'delete'])],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        if ($data['action'] === 'delete' && ! $request->user()->isSuperAdmin()) {
            return response()->json(['message' => 'Forbidden: only super_admin can bulk delete organizations.'], 403);
        }

        $query = Organization::whereIn('id', $data['ids']);

        $affected = match ($data['action']) {
            'activate' => $query->update(['status' => 'active']),
            'deactivate' => $query->update(['status' => 'inactive']),
            'delete' => $query->delete(),
        };

        AuditLogService::record("organization.bulk_{$data['action']}", null, null, [
            'ids' => $data['ids'],
            'affected' => $affected,
        ]);

        return response()->json(['affected' => $affected]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->filteredQuery($request)->withCount('agents')->orderBy('id');

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['ID', 'Name', 'Slug', 'Email', 'Status', 'Wallet Balance', 'Agents', 'SMS', 'Call Transfer', 'Caller Memory', 'Created At']);

            $query->chunk(500, function ($orgs) use ($handle) {
                foreach ($orgs as $org) {
                    fputcsv($handle, [
                        $org->id,
                        $org->name,
                        $org->slug,
                        $org->email,
                        $org->status,
                        $org->wallet_balance,
                        $org->agents_count,
                        $org->has_sms ? 'Yes' : 'No',
                        $org->has_call_transfer ? 'Yes' : 'No',
                        $org->has_caller_memory ? 'Yes' : 'No',
                        $org->created_at?->toIso8601String(),
                    ]);
                }
            });

            fclose($handle);
        }, 'organizations-export.csv', ['Content-Type' => 'text/csv']);
    }

    private function filteredQuery(Request $request): Builder
    {
        $query = Organization::query();

        $status = $request->string('status')->toString();
        if ($status === 'trashed') {
            $query->onlyTrashed();
        } elseif (in_array($status, ['active', 'inactive'], true)) {
            $query->where('status', $status);
        }

        if ($search = trim($request->string('search')->toString())) {
            $query->where(function (Builder $q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($dateFrom = $request->string('date_from')->toString()) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo = $request->string('date_to')->toString()) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        foreach (['has_sms', 'has_call_transfer', 'has_caller_memory'] as $flag) {
            if ($request->has($flag) && $request->input($flag) !== '' && $request->input($flag) !== null) {
                $query->where($flag, filter_var($request->input($flag), FILTER_VALIDATE_BOOLEAN));
            }
        }

        return $query;
    }
}
