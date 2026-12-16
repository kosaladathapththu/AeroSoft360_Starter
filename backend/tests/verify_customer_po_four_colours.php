<?php
$done=false;register_shutdown_function(function()use(&$done){if(!$done)exit(1);});
require __DIR__.'/verify_connected_workflows.php';
use Illuminate\Support\Facades\DB;
$template=DB::table('article_set_templates')->insertGetId(['article_id'=>1,'status'=>'active']);
foreach(['40','41','42','43','44'] as $size)DB::table('article_set_items')->insert(['set_template_id'=>$template,'size_label'=>$size,'quantity'=>2,'unit_price'=>1450,'sort_order'=>(int)$size]);
$stockBefore=DB::table('finished_goods_stock')->sum('quantity');
// Reproduce production: a high existing suffix with gaps in record count.
$prefix='CPO-'.now()->format('ym').'-';
DB::table('customer_pos')->insert(['number'=>$prefix.'0059','customer_id'=>1,'sales_rep_id'=>1,'po_date'=>'2026-12-15','sale_type'=>'credit','status'=>'draft','total'=>0]);
DB::table('customer_pos')->insert(['number'=>$prefix.'MANUAL','customer_id'=>1,'sales_rep_id'=>1,'po_date'=>'2026-12-15','sale_type'=>'credit','status'=>'draft','total'=>0]);
$lines=array_map(fn($colour)=>['article_id'=>1,'order_mode'=>'badge','set_template_id'=>$template,'set_item_id'=>null,'colour'=>$colour,'quantity'=>1,'rate'=>null],['BLACK','TAN','BROWN','BLUE']);
$result=$salesController->storePo(req(['customer_id'=>1,'sales_rep_id'=>1,'po_date'=>'2026-12-15','sale_type'=>'credit','cash_amount'=>0,'lines'=>$lines]))->getData(true);
check($result['number']===$prefix.'0060','Numbering skips record-count gaps and follows highest existing monthly number');
$second=$salesController->storePo(req(['customer_id'=>1,'sales_rep_id'=>1,'po_date'=>'2026-12-15','sale_type'=>'credit','cash_amount'=>0,'lines'=>$lines]))->getData(true);
check($second['number']===$prefix.'0061','Next customer PO advances without reusing an existing number');
$stored=DB::table('customer_po_lines')->where('customer_po_id',$result['id'])->get();
check($stored->count()===4 && (float)$stored->sum('pieces')===40.0,'Four colours with one ten-piece set each create forty PO pieces');
check((float)$result['total']===58000.0,'Customer PO matches the shown LKR 58000 total at 1450 per piece');
check((float)DB::table('finished_goods_stock')->sum('quantity')===(float)$stockBefore,'Creating customer PO does not issue inventory');
$done=true;
