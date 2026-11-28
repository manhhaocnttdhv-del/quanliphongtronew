<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\House;
use Illuminate\Http\Request;
use Carbon\Carbon;
use App\Services\AnnouncementDeliveryService;
use Illuminate\Support\Facades\DB;

class AnnouncementController extends Controller
{
    public function index()
    {
        $announcements = Announcement::with('house')->orderBy('is_pinned', 'desc')->latest()->paginate(15);
        return view('admin.announcements.index', compact('announcements'));
    }

    public function create()
    {
        $houses = House::all();
        return view('admin.announcements.create', compact('houses'));
    }

    public function store(Request $request, AnnouncementDeliveryService $delivery)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'house_id' => 'nullable|exists:houses,id',
            'type' => 'required|in:notice,warning,event',
            'is_pinned' => 'boolean',
            'publish_now' => 'sometimes|boolean',
        ]);

        $published_at = $request->boolean('publish_now') ? Carbon::now() : null;
        unset($validated['publish_now']);

        $validated['is_pinned'] = $request->boolean('is_pinned');

        DB::transaction(function () use ($validated, $published_at, $delivery) {
            $announcement = Announcement::create($validated + ['published_at' => $published_at]);
            $delivery->sync($announcement);
        });

        return redirect()->route('admin.announcements.index')->with('success', 'Đã tạo thông báo mới!');
    }

    public function show(Announcement $announcement)
    {
        return redirect()->route('admin.announcements.edit', $announcement);
    }

    public function edit(Announcement $announcement)
    {
        $houses = House::all();
        return view('admin.announcements.edit', compact('announcement', 'houses'));
    }

    public function update(Request $request, Announcement $announcement, AnnouncementDeliveryService $delivery)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'house_id' => 'nullable|exists:houses,id',
            'type' => 'required|in:notice,warning,event',
            'is_pinned' => 'sometimes|boolean',
            'publish_now' => 'sometimes|boolean',
            'withdraw' => 'sometimes|boolean',
        ]);
        unset($validated['publish_now'], $validated['withdraw']);

        $validated['is_pinned'] = $request->boolean('is_pinned');
        
        DB::transaction(function () use ($request, $announcement, $validated, $delivery) {
            $announcement = Announcement::lockForUpdate()->findOrFail($announcement->id);
            if ($request->boolean('withdraw')) {
                $validated['published_at'] = null;
            } elseif ($request->boolean('publish_now') && (! $announcement->published_at || $announcement->published_at->isFuture())) {
                $validated['published_at'] = Carbon::now();
            }
            $announcement->update($validated);
            $delivery->sync($announcement);
        }, 3);

        return redirect()->route('admin.announcements.index')->with('success', 'Cập nhật thông báo thành công!');
    }

    public function destroy(Announcement $announcement, AnnouncementDeliveryService $delivery)
    {
        DB::transaction(function () use ($announcement, $delivery) {
            $announcement = Announcement::lockForUpdate()->findOrFail($announcement->id);
            $delivery->remove($announcement);
            $announcement->delete();
        });
        return redirect()->route('admin.announcements.index')->with('success', 'Đã xóa thông báo!');
    }
}
