<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AgentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Agent::query()
            ->with('organization:id,name,slug')
            ->orderByDesc('id');

        if ($orgId = $request->integer('organization_id')) {
            $query->where('organization_id', $orgId);
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($direction = $request->string('direction')->toString()) {
            $query->where('direction', $direction);
        }

        if ($callType = $request->string('call_type')->toString()) {
            $query->where('call_type', $callType);
        }

        if ($search = trim($request->string('search')->toString())) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%");
            });
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return response()->json($query->paginate($perPage));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'organization_id' => ['required', 'exists:organizations,id'],
            'name' => ['required', 'string', 'max:255'],
            'phone_number' => ['required', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
            'voice' => ['required', 'string', 'max:64'],
            'languages' => ['required', 'array', 'min:1'],
            'languages.*' => ['string', 'max:32'],
            'direction' => ['required', Rule::in(['inbound', 'outbound'])],
            'call_type' => ['required', Rule::in(['sip', 'web'])],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'call_transfer_settings' => ['nullable', 'array'],
            'call_transfer_settings.enabled' => ['sometimes', 'boolean'],
            'call_transfer_settings.transfer_number' => ['nullable', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
            'call_transfer_settings.condition' => ['nullable', 'string', 'max:255'],
        ]);

        $agent = Agent::create($data);
        $agent->load('organization:id,name,slug');

        AuditLogService::record('agent.created', $agent, null, $agent->toArray());

        return response()->json(['agent' => $agent], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $agent = Agent::findOrFail($id);
        $old = $agent->toArray();

        $data = $request->validate([
            'organization_id' => ['sometimes', 'exists:organizations,id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'phone_number' => ['sometimes', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
            'voice' => ['sometimes', 'string', 'max:64'],
            'languages' => ['sometimes', 'array', 'min:1'],
            'languages.*' => ['string', 'max:32'],
            'direction' => ['sometimes', Rule::in(['inbound', 'outbound'])],
            'call_type' => ['sometimes', Rule::in(['sip', 'web'])],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'call_transfer_settings' => ['nullable', 'array'],
            'call_transfer_settings.enabled' => ['sometimes', 'boolean'],
            'call_transfer_settings.transfer_number' => ['nullable', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
            'call_transfer_settings.condition' => ['nullable', 'string', 'max:255'],
        ]);

        $agent->update($data);
        $agent->load('organization:id,name,slug');

        AuditLogService::record('agent.updated', $agent, $old, $agent->toArray());

        return response()->json(['agent' => $agent]);
    }

    public function destroy(int $id): JsonResponse
    {
        $agent = Agent::findOrFail($id);
        $old = $agent->toArray();
        $agent->delete();

        AuditLogService::record('agent.deleted', $agent, $old, null);

        return response()->json(['message' => 'Agent deleted.']);
    }
}
