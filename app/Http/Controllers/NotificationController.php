<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\NotificationChannel;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $items = $user->notifications()->latest()->limit(100)->get();
        $weekStart = Carbon::now()->startOfWeek();

        $groups = $items->groupBy(fn ($n) => match (true) {
            $n->created_at->isToday() => 'Aujourd’hui',
            $n->created_at->greaterThanOrEqualTo($weekStart) => 'Cette semaine',
            default => 'Plus ancien',
        })->map(fn ($group, $label) => [
            'label' => $label,
            'items' => $group->map(fn ($n) => [
                'id' => $n->id,
                'title' => $n->data['title'] ?? '',
                'body' => $n->data['body'] ?? '',
                'tone' => $n->data['tone'] ?? 'info',
                'event' => $n->data['event'] ?? null,
                'channels' => $n->data['channels'] ?? [],
                'unread' => $n->read_at === null,
                'when' => $n->created_at->isToday()
                    ? ($n->created_at->diffInHours() < 1 ? 'Il y a '.max(1, (int) $n->created_at->diffInMinutes()).' min' : 'Il y a '.(int) $n->created_at->diffInHours().' h')
                    : Present::human($n->created_at),
            ])->values(),
        ])->values();

        return Inertia::render('Notifications', [
            'groups' => $groups,
            'unread' => $user->unreadNotifications()->count(),
            'channels' => NotificationChannel::query()->orderBy('id')->get(['id', 'event', 'label', 'platform', 'email', 'sms']),
            'canEditChannels' => $user->can('settings.manage'),
        ]);
    }

    public function open(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();
        $url = $notification->data['url'] ?? null;

        // N'accepte que des liens internes à la plateforme.
        return $url && str_starts_with($url, config('app.url')) ? redirect($url) : redirect()->route('notifications.index');
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back();
    }

    public function channels(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'channels' => ['required', 'array'],
            'channels.*.id' => ['required', 'uuid', 'exists:notification_channels,id'],
            'channels.*.platform' => ['boolean'],
            'channels.*.email' => ['boolean'],
            'channels.*.sms' => ['boolean'],
        ]);

        foreach ($data['channels'] as $row) {
            NotificationChannel::query()->whereKey($row['id'])->update([
                'platform' => $row['platform'] ?? false,
                'email' => $row['email'] ?? false,
                'sms' => $row['sms'] ?? false,
            ]);
        }
        AuditLog::record('settings.notifications', 'Canaux de notification modifiés');

        return back()->with('success', 'Canaux de notification enregistrés.');
    }
}
