<?php
namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

final class SalesPortalController
{
    private function representative(Request $request): int
    {
        $user = $request->attributes->get('auth_user');
        abort_unless($user && $user->role_code === 'sales_person', 403);
        abort_unless($user->sales_rep_id && DB::table('sales_representatives')
            ->where('id', $user->sales_rep_id)->where('status', 'active')->exists(),
            403, 'Your salesperson profile is unavailable. Contact your administrator.');
        return (int) $user->sales_rep_id;
    }

    public function index(Request $request)
    {
        $rep = $this->representative($request);
        // Explicit fields are intentional: no costs, margins or accounting data.
        $articles = DB::table('articles')->where('status', 'active')->orderBy('code')
            ->get(['id', 'code', 'name', 'category']);
        $items = DB::table('article_set_items as i')
            ->join('article_set_templates as s', 's.id', '=', 'i.set_template_id')
            ->join('articles as a', 'a.id', '=', 's.article_id')
            ->where('s.status', 'active')->where('a.status', 'active')
            ->select('i.id', 'i.set_template_id', 's.article_id', 's.name as pack_name', 'i.size_label', 'i.colours', 'i.unit_price', 'i.quantity')
            ->when(Schema::hasColumn('article_set_items', 'price_available'), fn($q) => $q->addSelect('i.price_available'))
            ->orderBy('i.sort_order')->get();
        $pos = DB::table('customer_pos as p')->join('customers as c', 'c.id', '=', 'p.customer_id')
            ->where('p.sales_rep_id', $rep)->orderByDesc('p.id')
            ->get(['p.id', 'p.number', 'p.customer_po_reference', 'p.po_date', 'p.status', 'p.total', 'c.name as customer_name']);
        $lines = DB::table('customer_po_lines as l')->join('customer_pos as p', 'p.id', '=', 'l.customer_po_id')
            ->join('articles as a', 'a.id', '=', 'l.article_id')
            ->leftJoin('article_set_items as i', 'i.id', '=', 'l.set_item_id')
            ->where('p.sales_rep_id', $rep)
            ->get(['l.customer_po_id', 'a.code as article_code', 'i.size_label', 'l.colour', 'l.pieces', 'l.rate', 'l.line_total'])
            ->groupBy('customer_po_id');
        foreach ($pos as $po) $po->lines = $lines->get($po->id, collect())->values();
        app(\App\Services\Accounting\CustomerPoReviewService::class)->annotate($pos);
        return response()->json([
            'articles' => $articles, 'items' => $items, 'pos' => $pos,
            'customers' => DB::table('customers')->where('status', 'active')->orderBy('name')->get(['id', 'code', 'name', 'phone', 'address']),
        ]);
    }

    public function store(Request $request)
    {
        $rep = $this->representative($request);
        $data = $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('status', 'active')],
            'customer_po_reference' => 'nullable|string|max:80',
            'po_date' => 'required|date_format:Y-m-d',
            'sale_type' => 'required|in:cash,credit,mixed',
            'cash_amount' => 'nullable|required_if:sale_type,mixed|numeric|min:0',
            'lines' => 'required|array|min:1|max:100',
            'lines.*.set_item_id' => 'required|integer|exists:article_set_items,id',
            'lines.*.quantity' => 'required|integer|min:1|max:100000',
            'lines.*.colour' => 'nullable|string|max:80',
        ]);
        return DB::transaction(function () use ($data, $rep, $request) {
            $lines = [];
            foreach ($data['lines'] as $line) {
                $item = DB::table('article_set_items as i')
                    ->join('article_set_templates as s', 's.id', '=', 'i.set_template_id')
                    ->join('articles as a', 'a.id', '=', 's.article_id')
                    ->where('i.id', $line['set_item_id'])->where('s.status', 'active')->where('a.status', 'active')
                    ->select('i.*')->lockForUpdate()->first();
                abort_unless($item, 422, 'This article size is no longer available.');
                \App\Services\Accounting\FixedRateService::assertPriced($item);
                $colours = array_values(array_filter(array_map('trim', preg_split('/[,;]+/', $item->colours ?? ''))));
                $colour = trim($line['colour'] ?? '');
                abort_if($colours && !in_array($colour, $colours, true), 422, 'Choose an available colour for each article size.');
                abort_if(!$colours && $colour !== '', 422, 'This article size has no configured colour.');
                $lines[] = ['set_item_id' => $item->id, 'order_mode' => 'size', 'quantity' => $line['quantity'], 'colour' => $colour ?: null];
            }
            // Rebuild from validated fields; never forward custom rates, opening
            // balances, customer creation or another salesperson's identity.
            $safe = Request::create('/api/v1/customer-pos', 'POST', [
                'customer_id' => $data['customer_id'], 'sales_rep_id' => $rep,
                'customer_po_reference' => $data['customer_po_reference'] ?? null,
                'po_date' => $data['po_date'], 'sale_type' => $data['sale_type'],
                'cash_amount' => $data['cash_amount'] ?? null, 'lines' => $lines,
            ]);
            $safe->attributes->set('auth_user', $request->attributes->get('auth_user'));
            $response = app(SalesController::class)->storePo($safe);
            $po = $response->getData();
            DB::table('audit_logs')->insert([
                'event' => 'salesperson.po_submitted', 'entity_type' => 'customer_po', 'entity_id' => $po->id,
                'payload' => json_encode(['user_id' => $request->attributes->get('auth_user')->id, 'user_name' => $request->attributes->get('auth_user')->name, 'sales_rep_id' => $rep]), 'created_at' => now(),
            ]);
            return $response;
        }, 3);
    }
}
