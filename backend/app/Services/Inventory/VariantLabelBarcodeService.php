<?php
namespace App\Services\Inventory;
use Illuminate\Support\Facades\{DB, Schema};

final class VariantLabelBarcodeService
{
    public function find(string $article, string $size, string $colour): ?array
    {
        if (!Schema::hasTable('variant_label_barcodes')) return null;
        $identity=json_encode([BarcodeCatalogueService::normalize($article),BarcodeCatalogueService::normalize($size),ArticleColourBarcodeService::colourKey($colour)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $row=DB::table('variant_label_barcodes')->where('identity',$identity)->first();
        return $row ? $this->scan($row->value) : null;
    }

    public function issue(string $article, string $size, string $colour, int $user): array
    {
        abort_unless(Schema::hasTable('variant_label_barcodes'),503,'Register all supplied barcodes on the barcode screen first.');
        return DB::transaction(function()use($article,$size,$colour,$user){
            DB::table('users')->where('id',$user)->lockForUpdate()->first();
            // Every allocation locks the same seed row before reading a sequence.
            abort_unless(DB::table('variant_label_barcodes')->orderBy('id')->lockForUpdate()->first(),503,'Install the reviewed variant barcode register first.');
            if($existing=$this->find($article,$size,$colour))return $existing;
            $last=DB::table('variant_label_barcodes')->orderByDesc('id')->first();
            $next=$last ? (int)substr($last->value,5)+1 : 1;
            $value='AS26V'.str_pad((string)$next,7,'0',STR_PAD_LEFT);
            DB::table('variant_label_barcodes')->insert(['value'=>$value,
                'identity'=>json_encode([BarcodeCatalogueService::normalize($article),BarcodeCatalogueService::normalize($size),ArticleColourBarcodeService::colourKey($colour)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                'article_code'=>$article,'size'=>BarcodeCatalogueService::normalize($size),'colour'=>ArticleColourBarcodeService::colourKey($colour),'created_at'=>now()]);
            (new BarcodeCatalogueService())->audit('barcode.variant_label_issued',0,['value'=>$value,'article'=>$article,'size'=>$size,'colour'=>$colour,'user_id'=>$user]);
            return $this->scan($value);
        });
    }
    public function scan(string $value): ?array
    {
        if (!Schema::hasTable('variant_label_barcodes')) return null;
        $row=DB::table('variant_label_barcodes')->where('value',trim($value))->first();
        if (!$row) return null;
        $article=DB::table('articles')->where('code',$row->article_code)->first();
        return ['barcode_id'=>null,'value'=>$row->value,'label_kind'=>'article_size_colour','variant_label_barcode_id'=>(int)$row->id,
            'article_number'=>$row->article_code,'name'=>$article?->name ?? $row->article_code,'category'=>$article?->category ?? '',
            'size'=>$row->size,'colour'=>$row->colour,'active'=>$article && $article->status==='active','article_status'=>$article?->status ?? 'missing'];
    }
}
