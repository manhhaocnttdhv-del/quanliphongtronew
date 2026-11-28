<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use Illuminate\Http\Request;

class AnnouncementController extends Controller
{
    public function index(Request $request)
    {
        $announcements = Announcement::visibleTo($request->user())->with('house')
            ->orderByDesc('is_pinned')->orderByDesc('published_at')->paginate(10);

        return view('tenant.announcements.index', compact('announcements'));
    }

    public function show(Request $request, Announcement $announcement)
    {
        abort_unless(Announcement::visibleTo($request->user())->whereKey($announcement->id)->exists(), 404);
        $announcement->load('house');

        return view('tenant.announcements.show', compact('announcement'));
    }
}
