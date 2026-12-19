<?php
namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class CustomerPoReviewService
{
    public function annotate(iterable $pos): void
    {
        $rows = collect($pos);
        $events = Schema::hasTable('audit_logs') ? DB::table('audit_logs')
            ->where('entity_type', 'customer_po')->whereIn('entity_id', $rows->pluck('id'))
            ->whereIn('event', ['salesperson.po_submitted', 'customer_po.created', 'customer_po.acceptance'])
            ->orderBy('id')->get()->groupBy('entity_id') : collect();
        $names = collect();
        $userIds = $events->flatten(1)->map(fn($e) => json_decode($e->payload, true)['user_id'] ?? null)->filter()->unique();
        if ($userIds->isNotEmpty() && Schema::hasTable('users')) $names = DB::table('users')->whereIn('id', $userIds)->pluck('name', 'id');
        foreach ($rows as $po) {
            $history = $events->get($po->id, collect());
            $submitted = $history->firstWhere('event', 'salesperson.po_submitted');
            $created = $history->firstWhere('event', 'customer_po.created');
            $origin = $submitted ?? $created;
            $payload = $origin ? (json_decode($origin->payload, true) ?: []) : [];
            $decision = $history->where('event', 'customer_po.acceptance')->last();
            $review = $decision ? (json_decode($decision->payload, true) ?: []) : [];
            $po->submission_source = $submitted ? 'salesperson_portal' : ($created ? 'company' : 'unknown');
            $po->submission_source_label = $submitted ? 'Salesperson portal' : ($created ? 'Company entry' : 'Earlier record · source not recorded');
            $po->submitted_by = $payload['user_name'] ?? $names->get($payload['user_id'] ?? 0) ?? (isset($payload['user_id']) ? 'User #'.$payload['user_id'] : null);
            $po->submitted_at = $origin->created_at ?? null;
            $po->acceptance_status = $review['decision'] ?? ($submitted ? ($po->status === 'draft' ? 'pending' : 'processed') : 'not_required');
            $po->acceptance_label = [
                'pending'=>'Pending acceptance', 'accepted'=>'Accepted', 'rejected'=>'Rejected',
                'processed'=>'Processed before acceptance tracking', 'not_required'=>'No portal acceptance required',
            ][$po->acceptance_status] ?? 'Pending acceptance';
            $po->acceptance_reason = $review['reason'] ?? null;
            $po->reviewed_by = $review['user_name'] ?? $names->get($review['user_id'] ?? 0);
            $po->reviewed_at = $decision->created_at ?? null;
        }
    }

    public function assertAccepted(object $po): void
    {
        $this->annotate([$po]);
        abort_if($po->submission_source === 'salesperson_portal' && in_array($po->acceptance_status, ['pending', 'rejected'], true),
            422, 'Accept this salesperson PO before creating a sales order or invoice. Rejected POs cannot be processed.');
    }

    public function record(int $id, string $decision, string $reason, ?object $actor): void
    {
        DB::table('audit_logs')->insert([
            'event'=>'customer_po.acceptance', 'entity_type'=>'customer_po', 'entity_id'=>$id,
            'payload'=>json_encode(['decision'=>$decision, 'reason'=>$reason, 'user_id'=>$actor->id ?? null, 'user_name'=>$actor->name ?? null]),
            'created_at'=>now(),
        ]);
    }

    public function reopenAfterEdit(int $id, ?object $actor): void
    {
        $po = DB::table('customer_pos')->find($id);
        $this->annotate([$po]);
        if ($po->submission_source === 'salesperson_portal' && $po->acceptance_status !== 'pending') {
            $this->record($id, 'pending', 'PO changed by the company; a new acceptance decision is required.', $actor);
        }
    }
}
