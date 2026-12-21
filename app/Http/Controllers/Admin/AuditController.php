<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate([
            'action' => ['nullable', 'string', 'max:80'],
            'actor' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        $q = AuditLog::with('actor:id,name,email');
        if (! empty($f['action'])) {
            $q->where('action', 'like', addcslashes($f['action'], '%_').'%');
        }
        if (! empty($f['actor'])) {
            $t = '%'.addcslashes($f['actor'], '%_').'%';
            $q->whereHas('actor', fn ($a) => $a->withTrashed()->where('name', 'like', $t)->orWhere('email', 'like', $t));
        }
        if (! empty($f['from'])) {
            $q->where('created_at', '>=', $f['from']);
        }
        if (! empty($f['to'])) {
            $q->where('created_at', '<=', $f['to'].' 23:59:59');
        }

        return view('admin.audit.index', [
            'logs' => $q->latest('created_at')->paginate(40)->withQueryString(), 'f' => $f,
            'actions' => AuditLog::distinct()->orderBy('action')->pluck('action'),
        ]);
    }

    public function show(AuditLog $log)
    {
        return view('admin.audit.show', ['log' => $log->load('actor')]);
    }
}
