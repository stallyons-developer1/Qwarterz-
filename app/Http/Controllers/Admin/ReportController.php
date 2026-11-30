<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Report;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Chat and message reports: delete the message, ban the sender, or dismiss.
 */
class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status') === Report::RESOLVED ? Report::RESOLVED : Report::OPEN;

        return view('admin.reports.index', [
            'reports' => Report::with(['reporter', 'reportedUser', 'message'])
                ->where('status', $status)
                ->latest()
                ->paginate(25)
                ->withQueryString(),
            'status' => $status,
            'openCount' => Report::where('status', Report::OPEN)->count(),
        ]);
    }

    public function deleteMessage(Request $request, Report $report): RedirectResponse
    {
        $report->resolve('deleted', $request->user());
        $report->message?->delete();

        return back()->with('status', 'Message deleted.');
    }

    public function banSender(Request $request, Report $report): RedirectResponse
    {
        $sender = $report->reportedUser;
        if ($sender->is_admin) {
            return back()->with('error', 'Admins can\'t be banned.');
        }

        $report->resolve('banned', $request->user());
        $report->message?->delete();
        $sender->ban('Reported message: '.mb_strimwidth($report->body, 0, 180, '…'));
        DB::table('sessions')->where('user_id', $sender->id)->delete();

        return back()->with('status', "{$sender->name} is banned and the message was deleted.");
    }

    public function dismiss(Request $request, Report $report): RedirectResponse
    {
        $report->resolve('dismissed', $request->user());

        return back()->with('status', 'Report dismissed. The message stays.');
    }
}
