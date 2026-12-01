<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CreditPackage;
use App\Models\PackagePurchase;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CreditPackageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = CreditPackage::query()->orderBy('price_cents');

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        return response()->json([
            'packages' => $query->get(),
        ]);
    }

    public function purchases(Request $request): JsonResponse
    {
        $query = PackagePurchase::query()
            ->with(['organization:id,name,slug', 'creditPackage:id,name'])
            ->orderByDesc('id');

        if ($orgId = $request->integer('organization_id')) {
            $query->where('organization_id', $orgId);
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        return response()->json($query->paginate($request->integer('per_page', 15)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'price_cents' => ['required', 'integer', 'min:100'],
            'credits_given' => ['required', 'numeric', 'min:1'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $package = CreditPackage::create($data);

        AuditLogService::record('package.created', $package, null, $package->toArray());

        return response()->json(['package' => $package], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $package = CreditPackage::findOrFail($id);
        $old = $package->toArray();

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'price_cents' => ['sometimes', 'integer', 'min:100'],
            'credits_given' => ['sometimes', 'numeric', 'min:1'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $package->update($data);

        AuditLogService::record('package.updated', $package, $old, $package->fresh()->toArray());

        return response()->json(['package' => $package]);
    }

    public function destroy(int $id): JsonResponse
    {
        $package = CreditPackage::findOrFail($id);
        $old = $package->toArray();
        $package->delete();

        AuditLogService::record('package.deleted', $package, $old, null);

        return response()->json(['message' => 'Package deleted.']);
    }
}
