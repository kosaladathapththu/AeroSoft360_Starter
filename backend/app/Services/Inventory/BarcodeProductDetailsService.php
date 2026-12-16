<?php
namespace App\Services\Inventory;
use Illuminate\Support\Facades\{DB,Schema};

final class BarcodeProductDetailsService
{
    public function describe(array $details):array
    {
        $article=DB::table('articles')->where('code',$details['article_number'])->first();
        $variants=[];$groups=[];
        $add=function(string $size,string $colour)use(&$variants){
            $size=BarcodeCatalogueService::normalize($size);$colour=ArticleColourBarcodeService::colourKey($colour);
            if($size!=='' && $colour!=='')$variants[json_encode([$size,$colour])]=['size'=>$size,'colour'=>$colour];
        };
        if($article && Schema::hasTable('article_set_items') && Schema::hasTable('article_set_templates')){
            $query=DB::table('article_set_items as i')->join('article_set_templates as t','t.id','=','i.set_template_id')->where('t.article_id',$article->id);
            if(Schema::hasColumn('article_set_templates','status'))$query->where('t.status','active');
            foreach($query->select('i.size_label','i.colours')->get() as $row)foreach(BarcodeCatalogueService::colours($row->colours) as $colour)$add($row->size_label,$colour);
        }
        if(Schema::hasTable('variant_label_barcodes'))foreach(DB::table('variant_label_barcodes')->where('article_code',$details['article_number'])->get(['size','colour']) as $row)$add($row->size,$row->colour);
        $add($details['size'] ?? '',$details['colour'] ?? '');
        if(Schema::hasTable('gender_label_barcodes'))$groups=DB::table('gender_label_barcodes')->where('article_code',$details['article_number'])->pluck('audience')->all();
        if(!empty($details['audience']))$groups[]=$details['audience'];
        $variants=array_values($variants);
        usort($variants,fn($a,$b)=>strnatcasecmp($a['size'],$b['size'])?:strnatcasecmp($a['colour'],$b['colour']));
        $balances=[];$quantity=0.0;
        $rows=$article && Schema::hasTable('finished_goods_stock')?DB::table('finished_goods_stock')->where('article_id',$article->id)->get():collect();
        $hasTotal=$rows->contains('size_label','__ARTICLE_TOTAL__');
        foreach($rows as $row){
            $qty=(float)$row->quantity;$quantity+=$qty;
            if($hasTotal && $row->size_label!=='__ARTICLE_TOTAL__' && $qty===0.0)continue;
            $isTotal=$row->size_label==='__ARTICLE_TOTAL__';$isColour=str_starts_with($row->size_label,'__COLOUR__:');
            $balances[]=['scope'=>$isTotal?'article':($isColour?'colour':'size'),'size'=>$isTotal||$isColour?null:$row->size_label,'colour'=>$isColour?substr($row->size_label,11):null,'quantity'=>$qty];
        }
        $colours=array_column($variants,'colour');
        if(Schema::hasTable('article_colour_barcodes'))$colours=array_merge($colours,DB::table('article_colour_barcodes')->where('article_code',$details['article_number'])->pluck('colour')->map(fn($c)=>ArticleColourBarcodeService::colourKey($c))->all());
        $details['stock_quantity']=$quantity;
        $details['available_variants']=$variants;
        $details['available_sizes']=array_values(array_unique(array_column($variants,'size')));
        $details['available_colours']=array_values(array_unique($colours));
        $details['available_groups']=array_values(array_unique($groups));
        $details['stock_balances']=$balances;
        $details['stock_note']=$hasTotal?'Stock is recorded as an article total. Separate size/colour quantities are not recorded.':($balances?'The stock rows below show the recorded quantity scope. Catalogue combinations do not represent counted pieces.':'No stock quantity has been recorded for this article.');
        return $details;
    }
}
