<?php
namespace App\Http\Controllers\Api;

use App\Services\Accounting\CustomerPoReviewService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CustomerPoReviewController
{
    public function store(Request $request, int $id, CustomerPoReviewService $reviews)
    {
        $data = $request->validate([
            'decision'=>'required|in:accepted,rejected', 'reason'=>'nullable|string|max:1000',
            'expected_status'=>'required|in:pending,accepted,rejected',
        ]);
        $reason = trim($data['reason'] ?? '');
        abort_if($data['decision'] === 'rejected' && $reason === '', 422, 'Enter a reason for rejecting this PO.');
        return DB::transaction(function () use ($request, $id, $data, $reason, $reviews) {
            $po = DB::table('customer_pos')->where('id', $id)->lockForUpdate()->first();
            abort_unless($po, 404, 'Customer PO not found.');
            abort_unless($po->status === 'draft', 422, 'A processed or closed PO cannot be accepted or rejected.');
            $reviews->annotate([$po]);
            abort_unless($po->submission_source === 'salesperson_portal', 422, 'Acceptance applies to salesperson portal submissions.');
            abort_unless($po->acceptance_status === $data['expected_status'], 409, 'This PO decision changed. Refresh the list before reviewing it again.');
            abort_if($po->acceptance_status === $data['decision'], 422, 'This decision is already recorded. Refresh the PO list.');
            $reviews->record($id, $data['decision'], $reason, $request->attributes->get('auth_user'));
            $reviews->annotate([$po]);
            return response()->json($po);
        });
    }
}
