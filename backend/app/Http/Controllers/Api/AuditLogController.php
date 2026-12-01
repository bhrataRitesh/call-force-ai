<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AuditLog::query()
            ->with('admin:id,name,email,role')
            ->orderByDesc('id');

        if ($action = $request->string('action')->toString()) {
            $query->where('action', 'like', "%{$action}%");
        }

        if ($adminId = $request->integer('admin_id')) {
            $query->where('admin_id', $adminId);
        }

        return response()->json($query->paginate($request->integer('per_page', 25)));
    }
}
