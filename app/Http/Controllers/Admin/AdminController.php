<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DocumentType;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\EquipmentCategory;
use App\Models\NotificationChannel;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\User;
use App\Services\BackupService;
use App\Support\Permissions;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminController extends Controller
{
    public function index(Request $request): Response
    {
        $tab = in_array($request->query('tab'), ['accounts', 'journal', 'settings'], true) ? $request->query('tab') : 'accounts';
        $search = trim((string) $request->query('search', ''));

        $users = User::query()->with('organization')
            ->when($search, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")
                ->orWhere('username', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
            ->orderByDesc('is_active')->orderByRaw("FIELD(role, 'manager', 'admin', 'technician', 'user')")->orderBy('name')
            ->get()->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'username' => $u->username, 'email' => $u->email, 'phone' => $u->phone,
                'role' => $u->role->toArray(), 'organization_id' => $u->organization_id,
                'organization' => $u->organization?->display_name ?? 'Tous',
                'is_active' => $u->is_active, 'last_login' => Present::human($u->last_login_at) ?? 'Jamais',
                'is_self' => $u->id === $request->user()->id,
            ]);

        $logs = $tab === 'journal' ? AuditLog::query()->latest('id')
            ->when($request->query('action'), fn ($q, $a) => $q->where('action', 'like', $a.'%'))
            ->paginate(30)->withQueryString()
            ->through(fn (AuditLog $l) => [
                'id' => $l->id, 'actor' => $l->actor_name, 'action' => $l->action, 'description' => $l->description,
                'when' => Present::dateTime($l->created_at), 'ip' => $l->ip_address,
            ]) : null;

        $backup = Setting::get('last_backup');

        return Inertia::render('Admin/Index', [
            'tab' => $tab,
            'search' => $search,
            'users' => $users,
            'matrix' => Permissions::matrix(),
            'roles' => Role::options(),
            'organizations' => Organization::query()->withCount('equipment')->orderBy('short_name')->get()->map(fn (Organization $o) => [
                ...Present::organization($o),
                'address' => $o->address, 'contact_name' => $o->contact_name, 'contact_phone' => $o->contact_phone,
                'contact_email' => $o->contact_email, 'is_active' => $o->is_active, 'equipment_count' => $o->equipment_count,
                'qr_url' => route('public.organization', $o->qr_token),
                'labels_url' => route('organizations.labels', $o),
            ]),
            'categories' => EquipmentCategory::query()->withCount('equipment')->orderBy('name')->get(['id', 'name', 'code']),
            'documentTypes' => DocumentType::options(),
            'channels' => NotificationChannel::query()->orderBy('id')->get(['id', 'event', 'label', 'platform', 'email', 'sms']),
            'backup' => [
                'last' => $backup['at'] ?? null,
                'status' => $backup['status'] ?? null,
                'file' => $backup['file'] ?? null,
                'message' => $backup['message'] ?? null,
            ],
            'logs' => $logs,
        ]);
    }

    public function backup(BackupService $backups): RedirectResponse
    {
        $result = $backups->run();

        return back()->with($result['status'] === 'success' ? 'success' : 'error', $result['message']);
    }
}
