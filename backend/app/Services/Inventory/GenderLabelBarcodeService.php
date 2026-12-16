<?php
namespace App\Services\Inventory;
use Illuminate\Support\Facades\{DB,Schema};
final class GenderLabelBarcodeService {
    public function scan(string $value):?array {
        if(!Schema::hasTable('gender_label_barcodes'))return null;
        $row=DB::table('gender_label_barcodes')->where('value',trim($value))->first();if(!$row)return null;
        $article=DB::table('articles')->where('code',$row->article_code)->first();
        return ['barcode_id'=>null,'value'=>$row->value,'label_kind'=>'article_gender','article_number'=>$row->article_code,
            'name'=>$article?->name ?? $row->article_code,'category'=>$article?->category ?? '', 'audience'=>$row->audience,
            'size'=>'','colour'=>'','active'=>$article && $article->status==='active','article_status'=>$article?->status ?? 'missing'];
    }
}
