<?php
namespace App\Services\Inventory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
final class ArticleBarcodeService
{
    public function find(string $code):?object {
        if(!Schema::hasTable('article_barcodes'))return null;
        return DB::table('article_barcodes')->where('article_key',strtoupper(trim($code)))->first();
    }
    public function details(object $row):array {
        $article=DB::table('articles')->where('code',$row->article_code)->first();
        return ['barcode_id'=>null,'article_barcode_id'=>(int)$row->id,'label_kind'=>'article','value'=>$row->value,'article_number'=>$row->article_code,
            'name'=>$article?->name ?? $row->article_code,'audience'=>$row->audience,'size'=>'','colour'=>'','category'=>$article?->category ?? '',
            'active'=>!$article||$article->status==='active','article_status'=>$article?->status ?? 'active'];
    }
    public function scan(string $value):?array {
        if(!Schema::hasTable('article_barcodes'))return null;
        $row=DB::table('article_barcodes')->where('value',$value)->first();
        return $row?$this->details($row):null;
    }
}
