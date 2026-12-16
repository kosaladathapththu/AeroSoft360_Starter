<?php
namespace App\Http\Controllers\Api;

use App\Services\Inventory\{ArticleBarcodeService, ArticleColourBarcodeService, BarcodeCatalogueService, FinishedGoodsInventoryService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class BarcodeStockController
{
    private function resolve(string $value): array
    {
        $details = (new \App\Services\Inventory\StockBarcodeLookup())->find($value);
        $article = DB::table('articles')->where('code', $details['article_number'])->first();
        if (!$article && in_array($details['label_kind'] ?? '', ['article_size_colour','article_gender'],true)) {
            return ['product'=>$details,'article_id'=>null,'new_inventory_article'=>true,
                'balances'=>[['key'=>'__ARTICLE_TOTAL__','label'=>'Total article quantity','quantity'=>0.0]]];
        }
        abort_unless($article, 422, 'This printed article has no inventory master. Add it in Pricing List first.');
        abort_unless($article->status === 'active' && $details['active'], 422, 'This article or barcode is inactive.');
        $rows = DB::table('finished_goods_stock')->where('article_id', $article->id)->get();
        $balances = [['key' => '__ARTICLE_TOTAL__', 'label' => 'Total article quantity', 'quantity' => (float)$rows->sum('quantity')]];
        return ['product' => $details, 'article_id' => (int)$article->id, 'balances' => $balances];
    }

    public function lookup(Request $request)
    {
        $d = $request->validate(['value' => 'required|string|max:160']);
        return response()->json($this->resolve(trim($d['value'])));
    }

    public function store(Request $request)
    {
        $d = $request->validate(['value' => 'required|string|max:160', 'balance_key' => 'required|string|max:255',
            'quantity' => 'required|integer|min:1|max:1000000', 'request_id' => 'required|uuid']);
        return DB::transaction(function () use ($request, $d) {
            $resolved = $this->resolve(trim($d['value']));
            if (!$resolved['article_id']) {
                $product=$resolved['product'];
                DB::table('articles')->insertOrIgnore(['code'=>$product['article_number'],'name'=>$product['name'],
                    'category'=>'','set_name'=>'Barcode inventory','pieces_per_set'=>1,'selling_price'=>0,'commission_rate'=>0,
                    'status'=>'active','created_at'=>now(),'updated_at'=>now()]);
                $resolved=$this->resolve(trim($d['value']));
            }
            DB::table('articles')->where('id', $resolved['article_id'])->lockForUpdate()->first();
            $resolved = $this->resolve(trim($d['value']));
            abort_unless(collect($resolved['balances'])->contains('key', $d['balance_key']), 422, 'Stock tracking changed. Scan again and select a balance.');
            $event = 'barcode-receipt:'.$d['request_id'];
            $previous = DB::table('finished_goods_movements')->where('event_key', $event)->first();
            if ($previous) {
                abort_unless((int)$previous->article_id === $resolved['article_id'] && $previous->size_label === $d['balance_key'] && (int)$previous->quantity === (int)$d['quantity'], 409, 'This save reference was already used for a different addition.');
            } else {
                // Consolidate existing balances only when the user saves an addition.
                // Preserve their sum and original movement history.
                app(FinishedGoodsInventoryService::class)->setArticleCount($resolved['article_id'], $resolved['balances'][0]['quantity'], date('Y-m-d'));
                app(FinishedGoodsInventoryService::class)->receiveBarcode($resolved['article_id'], $d['balance_key'], (int)$d['quantity'], $event);
                DB::table('audit_logs')->insert(['event' => 'inventory.barcode_received', 'entity_type' => 'article', 'entity_id' => $resolved['article_id'],
                    'payload' => json_encode($d + ['user_id' => $request->attributes->get('auth_user')->id]), 'created_at' => now()]);
            }
            return response()->json(['message' => $previous ? 'This stock addition was already saved.' : 'Stock increased successfully.', 'duplicate' => (bool)$previous] + $this->resolve(trim($d['value'])));
        });
    }
}
