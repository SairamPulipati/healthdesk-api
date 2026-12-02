<?php

namespace App\Http\Controllers;

use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AuditLogController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        if (! $request->user()?->isAdmin()) {
            abort(403, 'Only administrators may access HIPAA audit logs.');
        }

        $logs = AuditLog::query()
            ->with('user:id,name,email,role')
            ->when(
                $request->filled('auditable_type'),
                fn ($query) => $query->where('auditable_type', $request->string('auditable_type')->toString())
            )
            ->when(
                $request->filled('event'),
                fn ($query) => $query->where('event', $request->string('event')->toString())
            )
            ->orderByDesc('id')
            ->cursorPaginate(25);

        return AuditLogResource::collection($logs);
    }
}
