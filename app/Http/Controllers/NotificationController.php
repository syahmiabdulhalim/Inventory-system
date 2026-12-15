<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** The bell: each person sees and clears only their own alerts. */
class NotificationController extends Controller
{
    public function index(Request $request)
    {
        return view('notifications.index', ['notifications' => $request->user()->notifications()->paginate(20)]);
    }

    /** Polled by the bell once a minute. */
    public function unread(Request $request)
    {
        $unread = $request->user()->unreadNotifications();
        $latest = $unread->first();

        return response()->json([
            'count' => $unread->count(),
            'latest' => $latest ? ['id' => $latest->id, 'title' => $latest->data['title'], 'body' => $latest->data['body'], 'level' => $latest->data['level'] ?? 'warning'] : null,
        ]);
    }

    public function open(Request $request, string $id)
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();
        $url = $notification->data['url'] ?? '';

        // Only ever go somewhere inside this app.
        return Str::startsWith($url, url('/').'/') ? redirect()->to($url) : redirect()->route('notifications.index');
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', 'All alerts marked as read.');
    }
}
