<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\ClassificationNode;
use App\Models\Document;
use App\Models\Folder;
use App\Models\OrgUnit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $documents = Document::query()->visibleTo($user);

        return view('dashboard', [
            'stats' => [
                'drafts' => (clone $documents)->where('status', Document::DRAFT)->count(),
                'records' => (clone $documents)->where('status', Document::RECORD)->count(),
                'folders' => Folder::query()->visibleTo($user)->whereNull('closed_on')->count(),
                'headings' => ClassificationNode::query()->whereNull('closed_at')->count(),
                'units' => OrgUnit::query()->whereNull('dissolved_on')->count(),
                'users' => User::query()->where('is_active', true)->count(),
            ],
            'cycle' => [
                'drafts' => (clone $documents)->where('status', Document::DRAFT)->count(),
                'records' => (clone $documents)->where('status', Document::RECORD)->count(),
                'closed' => Folder::query()->visibleTo($user)->whereNotNull('closed_on')->whereNull('disposition_status')->count(),
                'due' => Folder::query()->visibleTo($user)->due()->count(),
                'disposed' => Folder::query()->visibleTo($user)->whereNotNull('disposition_status')->count(),
            ],
            'myDrafts' => Document::query()->visibleTo($user)
                ->where('status', Document::DRAFT)->where('created_by', $user->id)
                ->latest('id')->limit(5)->get(),
            'recent' => (clone $documents)->with('folder')->latest('id')->limit(8)->get(),
            'myEvents' => AuditEvent::query()->where('user_id', $user->id)->orderByDesc('id')->limit(6)->get(),
        ]);
    }
}
