<?php
// Real HTTP routes and controllers, using an isolated in-memory database only.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default'=>'sqlite', 'database.connections.sqlite'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'']]);
Illuminate\Support\Facades\DB::purge('sqlite');
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\Request;

$tables = [
    'roles'=>['code','name','created_at','updated_at'], 'permissions'=>['code'], 'role_permissions'=>['role_id','permission_id'],
    'users'=>['role_id','sales_rep_id','name','email','active','password','created_at','updated_at'],
    'access_tokens'=>['user_id','token_hash','expires_at','last_used_at','created_at','updated_at'],
    'customers'=>['code','name','phone','address','status'], 'sales_representatives'=>['code','name','status','channel','default_commission_rate','created_at','updated_at'],
    'articles'=>['code','name','category','status','production_cost','selling_price'],
    'article_set_templates'=>['article_id','name','status'],
    'article_set_items'=>['set_template_id','size_label','colours','unit_price','quantity','price_available','production_cost','sort_order'],
    'customer_pos'=>['number','customer_id','sales_rep_id','customer_po_reference','po_date','sale_type','status','total','cash_amount','credit_amount','created_at','updated_at'],
    'customer_po_lines'=>['customer_po_id','article_id','colour','order_mode','set_template_id','set_item_id','sets','pieces','rate','fixed_rate','custom_rate','fixed_rates','line_total','created_at','updated_at'],
    'sales_orders'=>['number','customer_po_id','customer_id','sales_rep_id','order_date','status','total','created_at','updated_at'],
    'sales_order_size_lines'=>['sales_order_id','article_id','size_label','colour','quantity','invoiced_quantity','rate','fixed_rate','created_at','updated_at'],
    'audit_logs'=>['event','entity_type','entity_id','payload','created_at'],
];
foreach ($tables as $table=>$columns) Schema::create($table, function($t) use($columns) {
    $t->id(); foreach($columns as $column) $t->string($column)->nullable();
});
DB::table('roles')->insert([['id'=>1,'code'=>'sales_person','name'=>'Salesperson'],['id'=>2,'code'=>'administrator','name'=>'Administrator']]);
DB::table('permissions')->insert([['id'=>1,'code'=>'workspace.view'],['id'=>2,'code'=>'accounting.manage'],['id'=>3,'code'=>'admin.manage']]);
// Deliberately retain legacy broad permissions to verify the hard restriction.
foreach([1,2] as $role) foreach([1,2,3] as $permission) DB::table('role_permissions')->insert(['role_id'=>$role,'permission_id'=>$permission]);
foreach([1,2,3] as $id) DB::table('users')->insert(['id'=>$id,'role_id'=>$id===3?2:1,'sales_rep_id'=>$id===3?null:$id,'name'=>'User '.$id,'email'=>'u'.$id.'@example.test','active'=>1]);
foreach(['rep-one'=>1,'rep-two'=>2,'admin'=>3] as $token=>$id) DB::table('access_tokens')->insert(['user_id'=>$id,'token_hash'=>hash('sha256',$token),'expires_at'=>now()->addHour()]);
DB::table('sales_representatives')->insert([['id'=>1,'name'=>'One','code'=>'R1','status'=>'active'],['id'=>2,'name'=>'Two','code'=>'R2','status'=>'active']]);
DB::table('customers')->insert(['id'=>1,'code'=>'C1','name'=>'Customer','phone'=>'0770000000','address'=>'Address','status'=>'active']);
DB::table('articles')->insert(['id'=>1,'code'=>'A1','name'=>'Article','category'=>'Shoes','status'=>'active','production_cost'=>98765,'selling_price'=>100]);
DB::table('article_set_templates')->insert(['id'=>1,'article_id'=>1,'name'=>'Standard','status'=>'active']);
DB::table('article_set_items')->insert(['id'=>1,'set_template_id'=>1,'size_label'=>'40','colours'=>'BLACK/TAN, BROWN','unit_price'=>100,'quantity'=>2,'price_available'=>1,'production_cost'=>98765,'sort_order'=>0]);
$limiter = new Illuminate\Cache\RateLimiter(new Illuminate\Cache\Repository(new Illuminate\Cache\ArrayStore()));
$limiter->for('api',fn($r)=>Illuminate\Cache\RateLimiting\Limit::perMinute(1000)->by($r->ip()));
$app->instance(Illuminate\Cache\RateLimiter::class,$limiter);
$kernel=$app->make(Illuminate\Contracts\Http\Kernel::class);
function httpPortal($method,$path,$token='rep-one',$body=[]) {
    global $kernel;
    $r=Request::create('/api/v1'.$path,$method,$body); $r->headers->set('Accept','application/json');
    if($token) $r->headers->set('Authorization','Bearer '.$token);
    return $kernel->handle($r);
}
function verifyPortal($condition,$label) { if(!$condition) throw new RuntimeException($label); echo "PASS $label\n"; }
verifyPortal(httpPortal('GET','/sales-portal',null)->getStatusCode()===401,'Anonymous access denied');
verifyPortal(httpPortal('GET','/sales-portal','admin')->getStatusCode()===403,'Portal requires a salesperson identity');
foreach([['GET','/workspace'],['GET','/sales/workspace'],['GET','/access'],['GET','/barcode/scan'],['GET','/customer-pos/1/export'],['POST','/customer-pos'],['POST','/sales-invoices/manual'],['POST','/customer-collections'],['POST','/users'],['PUT','/articles/1'],['DELETE','/customer-pos/1']] as [$method,$path]) {
    verifyPortal(httpPortal($method,$path)->getStatusCode()===403, "$method $path denied despite legacy permissions");
}
$response=httpPortal('GET','/sales-portal');
verifyPortal($response->getStatusCode()===200 && !str_contains($response->getContent(),'production_cost') && !str_contains($response->getContent(),'98765'),'Catalogue response exposes selling prices without costs');
$base=['customer_id'=>1,'sales_rep_id'=>2,'po_date'=>'2026-12-19','sale_type'=>'credit','opening_balance'=>10000,
    'lines'=>[['set_item_id'=>1,'quantity'=>3,'colour'=>'BLACK/TAN','rate'=>1]]];
$response=httpPortal('POST','/sales-portal/customer-pos','rep-one',$base);
if($response->getStatusCode()!==201) echo $response->getContent()."\n";
verifyPortal($response->getStatusCode()===201,'Salesperson can submit a real customer PO');
$po=json_decode($response->getContent(),true);
verifyPortal((int)$po['sales_rep_id']===1 && (float)$po['total']===300.0 && $po['status']==='draft','Server forces own identity, master selling price and company review status');
verifyPortal(DB::table('customer_po_lines')->value('custom_rate')===null && DB::table('audit_logs')->where('event','salesperson.po_submitted')->count()===1,'Custom rates ignored and submission attributed to login');
$own=json_decode(httpPortal('GET','/sales-portal')->getContent(),true);
$other=json_decode(httpPortal('GET','/sales-portal','rep-two')->getContent(),true);
verifyPortal(count($own['pos'])===1 && count($own['pos'][0]['lines'])===1 && count($other['pos'])===0,'Own PO history includes lines and hides other representatives orders');
foreach([
    array_replace($base,['lines'=>[['set_item_id'=>1,'quantity'=>0,'colour'=>'BROWN']]]),
    array_replace($base,['lines'=>[['set_item_id'=>1,'quantity'=>1.5,'colour'=>'BROWN']]]),
    array_replace($base,['lines'=>[['set_item_id'=>1,'quantity'=>1,'colour'=>'UNKNOWN']]]),
    array_replace($base,['lines'=>[['set_item_id'=>1,'quantity'=>1]]]),
    array_replace($base,['customer_id'=>null,'customer_name'=>'Unauthorised new customer']),
    array_replace($base,['sale_type'=>'mixed','cash_amount'=>999]),
] as $invalid) verifyPortal(httpPortal('POST','/sales-portal/customer-pos','rep-one',$invalid)->getStatusCode()===422,'Invalid order rejected');
verifyPortal(DB::table('customer_pos')->count()===1 && DB::table('customer_po_lines')->count()===1,'Rejected submissions roll back PO and lines');
DB::table('article_set_items')->where('id',1)->update(['price_available'=>0]);
verifyPortal(httpPortal('POST','/sales-portal/customer-pos','rep-one',$base)->getStatusCode()===422,'Unpriced catalogue item rejected');
DB::table('article_set_items')->where('id',1)->update(['price_available'=>1]);
DB::table('article_set_templates')->where('id',1)->update(['status'=>'inactive']);
verifyPortal(httpPortal('POST','/sales-portal/customer-pos','rep-one',$base)->getStatusCode()===422,'Inactive price list pack rejected');
DB::table('sales_representatives')->where('id',1)->update(['status'=>'inactive']);
verifyPortal(httpPortal('GET','/sales-portal')->getStatusCode()===403,'Inactive salesperson blocked');
DB::table('users')->where('id',2)->update(['sales_rep_id'=>null]);
verifyPortal(httpPortal('GET','/sales-portal','rep-two')->getStatusCode()===403,'Missing salesperson link blocked');
$migration=require __DIR__.'/../database/migrations/2026_12_19_000001_restrict_salesperson_access.php';
$migration->up(); $migration->up();
verifyPortal(DB::table('role_permissions')->where('role_id',1)->count()===0 && DB::table('role_permissions')->where('role_id',2)->count()===3,'Migration removes only salesperson permissions and is repeatable');
verifyPortal(httpPortal('PUT','/roles/1','admin',['code'=>'renamed','name'=>'Salesperson','permission_ids'=>[2]])->getStatusCode()===422,'Restricted salesperson role cannot be renamed or granted ERP permissions');
DB::table('sales_representatives')->insert(['id'=>4,'name'=>'New salesperson','code'=>'R4','status'=>'active']);
$registration=['role_id'=>1,'sales_rep_id'=>4,'name'=>'Separate salesperson','email'=>'separate@example.test','password'=>'FixtureOnly123','active'=>true];
$registered=httpPortal('POST','/users','admin',$registration);
verifyPortal($registered->getStatusCode()===201 && !str_contains($registered->getContent(),'password'),'Administrator registers a separate login without returning password fields');
verifyPortal(httpPortal('POST','/users','admin',array_replace($registration,['email'=>'duplicate@example.test']))->getStatusCode()===422,'One salesperson profile cannot be shared by multiple logins');
$profilesBefore = DB::table('sales_representatives')->count();
$automaticRegistration = array_replace($registration, ['name'=>'Automatic salesperson', 'email'=>'automatic@example.test']);
unset($automaticRegistration['sales_rep_id']);
$automatic = httpPortal('POST','/users','admin',$automaticRegistration);
verifyPortal($automatic->getStatusCode()===201, 'Salesperson can be registered without manual linking');
$automaticUser = json_decode($automatic->getContent(),true);
$automaticId = (int)$automaticUser['sales_rep_id'];
verifyPortal($automaticId > 0 && DB::table('sales_representatives')->count()===$profilesBefore+1 &&
    DB::table('sales_representatives')->where('id',$automaticId)->value('name')==='Automatic salesperson', 'Registration creates a dedicated salesperson identity automatically');
$automaticLogin = json_decode(httpPortal('POST','/auth/login',null,['email'=>'automatic@example.test','password'=>'FixtureOnly123'])->getContent(),true);
verifyPortal(httpPortal('GET','/sales-portal',$automaticLogin['token'])->getStatusCode()===200, 'Automatically registered salesperson can open the portal');
DB::table('article_set_templates')->where('id',1)->update(['status'=>'active']);
$automaticPo = httpPortal('POST','/sales-portal/customer-pos',$automaticLogin['token'],$base);
verifyPortal($automaticPo->getStatusCode()===201 && (int)json_decode($automaticPo->getContent(),true)['sales_rep_id']===$automaticId, 'Automatic identity owns submitted customer POs');
$editAutomatic = array_replace($automaticRegistration,['name'=>'Renamed login','password'=>null,'sales_rep_id'=>null]);
$editedAutomatic = httpPortal('PUT','/users/'.$automaticUser['id'],'admin',$editAutomatic);
verifyPortal($editedAutomatic->getStatusCode()===200 && (int)json_decode($editedAutomatic->getContent(),true)['sales_rep_id']===$automaticId && DB::table('sales_representatives')->count()===$profilesBefore+1, 'Editing without a selector preserves identity and creates no duplicate');
$automaticHistory = json_decode(httpPortal('GET','/sales-portal',$automaticLogin['token'])->getContent(),true);
verifyPortal(count($automaticHistory['pos'])===1, 'Existing PO history stays visible after account editing');
$existingUser = DB::table('users')->where('id',4)->first();
$editExisting = array_replace($registration,['sales_rep_id'=>null,'password'=>null]);
verifyPortal(httpPortal('PUT','/users/'.$existingUser->id,'admin',$editExisting)->getStatusCode()===200 && (int)DB::table('users')->where('id',$existingUser->id)->value('sales_rep_id')===4, 'Legacy manually linked accounts keep their original identity');
$convert = ['role_id'=>1,'name'=>'Converted account','email'=>'u2@example.test','active'=>true];
$converted = httpPortal('PUT','/users/2','admin',$convert);
verifyPortal($converted->getStatusCode()===200 && (int)json_decode($converted->getContent(),true)['sales_rep_id']>0, 'An unlinked existing account gains its salesperson identity when saved');
$beforeInvalid = DB::table('sales_representatives')->count();
verifyPortal(httpPortal('POST','/users','admin',array_replace($automaticRegistration,['password'=>'short']))->getStatusCode()===422 && DB::table('sales_representatives')->count()===$beforeInvalid, 'Invalid registration leaves no orphan salesperson profile');
$login=httpPortal('POST','/auth/login',null,['email'=>'separate@example.test','password'=>'FixtureOnly123']);
verifyPortal($login->getStatusCode()===200,'Registered salesperson can sign in with their own credentials');
$loginData=json_decode($login->getContent(),true);
verifyPortal($loginData['user']['role_code']==='sales_person' && (int)$loginData['user']['sales_rep_id']===4 && httpPortal('GET','/sales-portal',$loginData['token'])->getStatusCode()===200,'New login opens the restricted portal');
verifyPortal(httpPortal('POST','/auth/logout',$loginData['token'])->getStatusCode()===200 && httpPortal('GET','/sales-portal',$loginData['token'])->getStatusCode()===401,'Sign out revokes the salesperson session');
DB::table('article_set_items')->insert(['id'=>2,'set_template_id'=>1,'size_label'=>'41','colours'=>'BLACK/TAN, BROWN','unit_price'=>150,'quantity'=>3,'price_available'=>1,'production_cost'=>98765,'sort_order'=>1]);
$packCatalogue=json_decode(httpPortal('GET','/sales-portal',$automaticLogin['token'])->getContent(),true);
verifyPortal((int)$packCatalogue['items'][0]['set_template_id']===1 && !str_contains(json_encode($packCatalogue),'production_cost'), 'Portal provides original size pack identities without cost data');
$completeSet = array_replace($base, ['lines'=>[
    ['set_item_id'=>1,'quantity'=>4,'colour'=>'BLACK/TAN'], ['set_item_id'=>2,'quantity'=>6,'colour'=>'BLACK/TAN'],
    ['set_item_id'=>1,'quantity'=>4,'colour'=>'BROWN'], ['set_item_id'=>2,'quantity'=>6,'colour'=>'BROWN'],
]]);
$setResponse=httpPortal('POST','/sales-portal/customer-pos',$automaticLogin['token'],$completeSet);
$setPo=json_decode($setResponse->getContent(),true);
verifyPortal($setResponse->getStatusCode()===201 && (float)$setPo['total']===2600.0, 'Complete set size/colour breakdown submits at original per-size selling prices');
verifyPortal((float)DB::table('customer_po_lines')->where('customer_po_id',$setPo['id'])->sum('pieces')===20.0, 'Two five-piece sets in each of two colours record twenty pieces');
$reviewPath='/customer-pos/'.$setPo['id'].'/acceptance';
$pendingHistory=json_decode(httpPortal('GET','/sales-portal',$automaticLogin['token'])->getContent(),true);
$pendingRow=collect($pendingHistory['pos'])->firstWhere('id',$setPo['id']);
verifyPortal($pendingRow['submission_source']==='salesperson_portal' && $pendingRow['submitted_by']==='Renamed login' && $pendingRow['acceptance_status']==='pending','Portal submission shows real source, submitter and pending acceptance');
$convertBody=['order_date'=>'2026-12-19','lines'=>DB::table('customer_po_lines')->where('customer_po_id',$setPo['id'])->get()->map(fn($l)=>['customer_po_line_id'=>$l->id,'set_item_id'=>$l->set_item_id,'quantity'=>$l->pieces])->all()];
verifyPortal(httpPortal('POST','/customer-pos/'.$setPo['id'].'/convert','admin',$convertBody)->getStatusCode()===422,'Pending salesperson PO cannot bypass acceptance through sales order API');
verifyPortal(httpPortal('POST',$reviewPath,$automaticLogin['token'],['decision'=>'accepted','expected_status'=>'pending'])->getStatusCode()===403,'Salesperson cannot accept their own PO');
verifyPortal(httpPortal('POST',$reviewPath,'admin',['decision'=>'rejected','expected_status'=>'pending','reason'=>'   '])->getStatusCode()===422,'Reject requires a meaningful reason');
$rejected=httpPortal('POST',$reviewPath,'admin',['decision'=>'rejected','expected_status'=>'pending','reason'=>'Please check sizes']);
verifyPortal($rejected->getStatusCode()===200 && json_decode($rejected->getContent(),true)['acceptance_status']==='rejected','Company can reject a portal PO');
$rejectedRow=collect(json_decode(httpPortal('GET','/sales-portal',$automaticLogin['token'])->getContent(),true)['pos'])->firstWhere('id',$setPo['id']);
verifyPortal($rejectedRow['acceptance_reason']==='Please check sizes' && $rejectedRow['reviewed_by']==='User 3','Salesperson sees rejection reason and who decided');
verifyPortal(httpPortal('POST','/customer-pos/'.$setPo['id'].'/convert','admin',$convertBody)->getStatusCode()===422,'Rejected PO cannot be converted');
$invoiceAttempt=httpPortal('POST','/customer-pos/'.$setPo['id'].'/invoice','admin',['invoice_date'=>'2026-12-19','sale_type'=>'credit','lines'=>[['article_id'=>1,'size_label'=>'40','quantity'=>1]]]);
verifyPortal($invoiceAttempt->getStatusCode()===422 && str_contains($invoiceAttempt->getContent(),'Accept this salesperson PO'), 'Direct PO invoice API also blocks rejected requests');
verifyPortal(httpPortal('POST',$reviewPath,'admin',['decision'=>'accepted','expected_status'=>'pending'])->getStatusCode()===409,'Stale acceptance decision is rejected');
$accepted=httpPortal('POST',$reviewPath,'admin',['decision'=>'accepted','expected_status'=>'rejected','reason'=>'Sizes confirmed']);
verifyPortal($accepted->getStatusCode()===200 && json_decode($accepted->getContent(),true)['acceptance_status']==='accepted','Company can record a corrected acceptance decision');
verifyPortal(DB::table('sales_orders')->count()===0 && DB::table('customer_pos')->where('id',$setPo['id'])->value('status')==='draft','Acceptance alone never creates an order or changes PO lifecycle');
$reviews=app(App\Services\Accounting\CustomerPoReviewService::class);
$editReviewed = array_replace($completeSet, ['sales_rep_id'=>$automaticId, 'lines'=>array_map(fn($line)=>$line+['order_mode'=>'size'], $completeSet['lines'])]);
$changed=httpPortal('PUT','/customer-pos/'.$setPo['id'],'admin',$editReviewed);
verifyPortal($changed->getStatusCode()===200, 'Company can edit a previously accepted draft PO');
$reopened=DB::table('customer_pos')->find($setPo['id']); $reviews->annotate([$reopened]);
verifyPortal($reopened->acceptance_status==='pending' && str_contains($reopened->acceptance_reason,'changed'),'Changed accepted PO requires a new acceptance decision');
httpPortal('POST',$reviewPath,'admin',['decision'=>'accepted','expected_status'=>'pending']);
$convertBody['lines']=DB::table('customer_po_lines')->where('customer_po_id',$setPo['id'])->get()->map(fn($l)=>['customer_po_line_id'=>$l->id,'set_item_id'=>$l->set_item_id,'quantity'=>$l->pieces])->all();
$convertedResponse=httpPortal('POST','/customer-pos/'.$setPo['id'].'/convert','admin',$convertBody);
if($convertedResponse->getStatusCode()!==201) echo $convertedResponse->getContent()."\n";
verifyPortal($convertedResponse->getStatusCode()===201 && DB::table('sales_orders')->count()===1,'Accepted salesperson PO can be converted normally');
verifyPortal(httpPortal('POST',$reviewPath,'admin',['decision'=>'rejected','expected_status'=>'accepted','reason'=>'Too late'])->getStatusCode()===422,'Processed PO cannot be rejected after order creation');
verifyPortal(DB::table('audit_logs')->where('entity_id',$setPo['id'])->where('event','customer_po.acceptance')->count()===4,'Every decision and reopening retains its audit history');
$legacy=(object)['id'=>999,'status'=>'draft']; $reviews->annotate([$legacy]);
verifyPortal($legacy->submission_source==='unknown' && $legacy->submitted_by===null && $legacy->acceptance_status==='not_required','Earlier source is labelled unrecorded rather than attributed to a guessed user');
echo "Sales portal checks complete. No ERP database was accessed.\n";
