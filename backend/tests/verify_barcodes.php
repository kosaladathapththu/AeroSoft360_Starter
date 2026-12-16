<?php
// All fixtures and migrations below run ONLY against an in-memory SQLite database.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true], 'cache.default' => 'array']);
Illuminate\Support\Facades\DB::purge('sqlite');
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\Request;
use App\Services\Inventory\BarcodeCatalogueService;
use App\Http\Controllers\Api\BarcodeController;
use App\Http\Controllers\Api\SalesController;
$barcodeTestsComplete = false;
register_shutdown_function(function () use (&$barcodeTestsComplete) { if (!$barcodeTestsComplete) exit(1); });

function checkBarcode($ok, $message) { if (!$ok) throw new RuntimeException($message); echo "PASS: $message\n"; }
function rejectsBarcode(callable $work, string $message) {
    try { $work(); } catch (Illuminate\Validation\ValidationException | Symfony\Component\HttpKernel\Exception\HttpException $e) { checkBarcode(true, $message); return; }
    throw new RuntimeException("Unexpectedly accepted: $message");
}
Schema::create('articles', function ($t) {
    $t->id(); $t->string('code')->unique(); $t->string('name'); $t->string('category'); $t->string('set_name')->nullable();
    $t->integer('pieces_per_set')->default(1); $t->decimal('selling_price',18,2)->default(0); $t->decimal('commission_rate',18,2)->default(0); $t->string('status')->default('active'); $t->timestamps();
});
Schema::create('article_set_templates', function ($t) { $t->id(); $t->foreignId('article_id')->constrained()->cascadeOnDelete(); $t->string('name'); $t->string('status')->default('active'); $t->timestamps(); $t->unique(['article_id','name']); });
Schema::create('article_set_items', function ($t) {
    $t->id(); $t->foreignId('set_template_id')->constrained('article_set_templates')->cascadeOnDelete(); $t->string('size_label');
    $t->string('item_code')->nullable(); $t->string('colours')->nullable(); $t->decimal('production_cost',18,2)->nullable(); $t->decimal('unit_price',18,2); $t->decimal('quantity',8,2)->default(1);
    $t->string('price_source')->nullable(); $t->timestamp('price_updated_at')->nullable(); $t->integer('sort_order')->default(0); $t->timestamps(); $t->unique(['set_template_id','size_label']);
});
Schema::create('catalog_terms', function ($t) { $t->id(); $t->string('kind'); $t->string('name'); $t->boolean('active'); $t->timestamps(); $t->unique(['kind','name']); });
Schema::create('audit_logs', function ($t) { $t->id(); $t->string('event'); $t->string('entity_type'); $t->unsignedBigInteger('entity_id'); $t->text('payload'); $t->timestamp('created_at'); });
Schema::create('users', function ($t) { $t->id(); $t->string('name'); $t->string('password'); });
Schema::create('customer_po_lines', function ($t) { $t->id(); $t->unsignedBigInteger('set_template_id')->nullable(); $t->unsignedBigInteger('set_item_id')->nullable(); });
$migration = require __DIR__.'/../database/migrations/2026_12_03_000001_create_barcode_management.php';
$migration->up(); $migration->up();
$audienceMigration = require __DIR__.'/../database/migrations/2026_12_03_000002_add_barcode_variant_audience.php';
$audienceMigration->up(); $audienceMigration->up();
$priceMigration = require __DIR__.'/../database/migrations/2026_12_03_000003_add_barcode_optional_prices.php';
$priceMigration->up(); $priceMigration->up();
checkBarcode(Schema::hasTable('product_barcodes'), 'Additive migration can resume without deleting records');
DB::table('users')->insert(['id'=>1,'name'=>'Test Administrator','password'=>Hash::make('FixtureOnly123')]);
DB::table('articles')->insert(['id'=>1,'code'=>'9009','name'=>'Slipon','category'=>'SLIPPON','status'=>'active','audience'=>'boys','created_at'=>now(),'updated_at'=>now()]);
DB::table('article_set_templates')->insert(['id'=>1,'article_id'=>1,'name'=>'Standard','status'=>'active']);
DB::table('article_set_items')->insert([
    ['id'=>1,'set_template_id'=>1,'size_label'=>'40','colours'=>'BLACK, BROWN','production_cost'=>500,'unit_price'=>1000],
    ['id'=>2,'set_template_id'=>1,'size_label'=>'41','colours'=>'BLACK/TAN','production_cost'=>550,'unit_price'=>1100],
    ['id'=>3,'set_template_id'=>1,'size_label'=>'42','colours'=>null,'production_cost'=>null,'unit_price'=>1200],
]);
function barcodeRequest(array $body = [], bool $admin = true): Request {
    $r = Request::create('/api/v1/barcode', 'POST', $body); $r->headers->set('Authorization','Bearer fixture-token');
    $r->attributes->set('auth_user',(object)['id'=>1]); $r->attributes->set('permissions',$admin ? ['admin.manage','workspace.view'] : ['workspace.view']); return $r;
}
$controller = new BarcodeController(); $service = new BarcodeCatalogueService();
rejectsBarcode(fn() => $controller->generate(barcodeRequest(['variants'=>[['article_id'=>1,'size'=>'40','colour'=>'BLACK']]])), 'Management requires administrator password confirmation');
rejectsBarcode(fn() => $controller->unlock(barcodeRequest(['password'=>'wrong'])), 'Wrong administrator password rejected');
$controller->unlock(barcodeRequest(['password'=>'FixtureOnly123']));
foreach (['40','41','42'] as $size) $controller->term(barcodeRequest(['kind'=>'size','name'=>$size,'active'=>true]));
foreach (['BLACK'=>'BLK','BROWN'=>'BRN','BLACK/TAN'=>'BLK-TAN'] as $name=>$code) $controller->term(barcodeRequest(['kind'=>'colour','name'=>$name,'code'=>$code,'active'=>true]));
$candidates = $service->candidates(1);
checkBarcode(count($candidates) === 4, 'Candidates preserve per-size colours and report missing colours');
checkBarcode(count(array_filter($candidates, fn($c)=>$c['eligible'])) === 3, 'Only three explicitly valid combinations are eligible');
rejectsBarcode(fn() => $service->issue([['article_id'=>1,'size'=>'41','colour'=>'BROWN']],1), 'Invalid size-colour Cartesian combination rejected');
$requested = [['article_id'=>1,'size'=>'40','colour'=>'BLACK'],['article_id'=>1,'size'=>'41','colour'=>'BLACK/TAN']];
$issued = $service->issue($requested,1); $service->issue($requested,1);
checkBarcode(DB::table('product_barcodes')->count() === 2, 'Repeated generation preserves one barcode per variant');
checkBarcode($issued[0]['value']==='9009-40-BLK' && $issued[1]['value']==='9009-41-BLK-TAN', 'Code 128 values and combined colour codes are stable');
$before = DB::table('product_barcodes')->count();
rejectsBarcode(fn() => $service->issue([['article_id'=>1,'size'=>'40','colour'=>'BROWN'],['article_id'=>1,'size'=>'42','colour'=>'BLACK']],1), 'Bulk issue with an invalid row is rejected atomically');
checkBarcode(DB::table('product_barcodes')->count() === $before && DB::table('article_variants')->count() === 2, 'Failed bulk issue rolls back variants, source links and barcodes');
$scanned = $service->details('9009-40-BLK');
checkBarcode($scanned['audience']==='boys' && $scanned['size']==='40' && $scanned['colour']==='BLACK' && !array_key_exists('selling_price',$scanned) && !array_key_exists('production_cost',$scanned), 'Scan details show group, size and colour; price and cost hidden by default');
DB::table('article_set_items')->where('id',1)->update(['unit_price'=>1500]);
checkBarcode(!array_key_exists('selling_price',$service->details('9009-40-BLK',true)) && $service->issue([$requested[0]],1)[0]['value']==='9009-40-BLK', 'Master price changes preserve barcodes and never expose price in scan details');
rejectsBarcode(fn() => BarcodeCatalogueService::protectSource(1,null), 'Barcode-linked source deletion blocked');
rejectsBarcode(fn() => BarcodeCatalogueService::protectSource(1,['size_label'=>'41','colours'=>'BLACK']), 'Barcode-linked size changes blocked');
rejectsBarcode(fn() => BarcodeCatalogueService::protectSource(1,['size_label'=>'40','colours'=>'BROWN']), 'Barcode-linked colour removal blocked');
BarcodeCatalogueService::protectSource(1,['size_label'=>'40','colours'=>'black, BROWN']);
checkBarcode(true,'Safe price edits and normalized spelling retain variant identities');
$colourId = DB::table('product_colours')->where('code','BLK')->value('id');
rejectsBarcode(fn() => $controller->term(barcodeRequest(['kind'=>'colour','id'=>$colourId,'name'=>'BLACK','code'=>'NEW','active'=>true])), 'Registered colour codes cannot be changed');
rejectsBarcode(fn() => $controller->term(barcodeRequest(['kind'=>'colour','name'=>'OTHER','code'=>'BLK','active'=>true])), 'Duplicate standardized colour code rejected');
$body = ['request_key'=>'a57a8491-aac5-43eb-8fcf-528679a6ea18','output'=>'pdf','width'=>60,'height'=>35,'show_price'=>false,'items'=>[['barcode_id'=>$scanned['barcode_id'],'quantity'=>3]]];
$job = $controller->printJob(barcodeRequest($body))->getData(true); $controller->printJob(barcodeRequest($body));
checkBarcode(DB::table('barcode_print_jobs')->count()===1 && (int)DB::table('barcode_print_job_items')->value('quantity')===3, 'Print retries are idempotent and custom quantities are recorded');
checkBarcode(!array_key_exists('selling_price',$job['items'][0]['snapshot']), 'Optional price excluded from stored label snapshots');
$legacyPrint=$controller->printJob(barcodeRequest(array_replace($body,['show_price'=>true])))->getData(true);
checkBarcode(!array_key_exists('selling_price',$legacyPrint['items'][0]['snapshot']) && json_decode(DB::table('barcode_print_jobs')->value('settings'),true)['show_price']===false, 'Legacy print requests cannot enable price display');
rejectsBarcode(fn() => $controller->printJob(barcodeRequest(array_replace($body,['height'=>10]))), 'Invalid label dimensions rejected');
rejectsBarcode(fn() => $controller->generate(barcodeRequest(['variants'=>$requested],false)), 'Read-only users cannot issue barcodes');
$variantId = $issued[0]['variant_id']; $controller->variant(barcodeRequest(['active'=>false]),$variantId);
rejectsBarcode(fn() => $controller->printJob(barcodeRequest(array_replace($body,['request_key'=>'61c87127-05a7-453c-a7ab-a0846b4b16c1']))), 'Retired variants cannot be printed');
checkBarcode(DB::table('barcode_print_jobs')->count()===1,'Rejected print request rolls back job history');
$controller->variant(barcodeRequest(['active'=>true]),$variantId);
$article = ['code'=>'NEW-1','name'=>'Girls slipper','category'=>'SLIPPER','audience'=>'girls','status'=>'active','sets'=>[['name'=>'Standard','items'=>[['size_label'=>'40','colours'=>'BLACK','quantity'=>1,'production_cost'=>600,'unit_price'=>1600]]]]];
$created = $controller->article(barcodeRequest($article))->getData(true);
checkBarcode(DB::table('articles')->where('id',$created['id'])->value('audience')==='girls' && DB::table('article_variants')->where('article_id',$created['id'])->count()===1 && DB::table('product_barcodes')->count()===2,'Article creation writes shared ERP master and variants without prematurely issuing barcodes');
$badArticle = array_replace($article, ['code'=>'INVALID-NEW','sets'=>[['name'=>'Standard','items'=>[['size_label'=>'NEW-SIZE','colours'=>'UNKNOWN COLOUR','quantity'=>1,'production_cost'=>600,'unit_price'=>1600]]]]]);
rejectsBarcode(fn() => $controller->article(barcodeRequest($badArticle)), 'Unknown colours cannot create article variants');
checkBarcode(!DB::table('articles')->where('code','INVALID-NEW')->exists() && !DB::table('product_sizes')->where('name','NEW-SIZE')->exists(), 'Failed article creation rolls back all master data changes');
$set = DB::table('article_set_templates')->where('article_id',$created['id'])->first();
$item = DB::table('article_set_items')->where('set_template_id',$set->id)->first();
$edit = array_replace($article,['expected_updated_at'=>DB::table('articles')->where('id',$created['id'])->value('updated_at'),'sets'=>[['id'=>$set->id,'name'=>'Standard','items'=>[array_replace((array)$item,['size_label'=>'41'])]]]]);
rejectsBarcode(fn() => $controller->article(barcodeRequest($edit),$created['id']), 'Shared article editor protects registered variant source identities');
DB::table('article_set_templates')->insert(['id'=>99,'article_id'=>1,'name'=>'Conflicting pack','status'=>'active']);
DB::table('article_set_items')->insert(['set_template_id'=>99,'size_label'=>'40','colours'=>'BLACK','production_cost'=>500,'unit_price'=>2000]);
checkBarcode(array_values(array_filter($service->candidates(1),fn($c)=>$c['size']==='40'&&$c['colour']==='BLACK'))[0]['price_conflict'], 'Conflicting prices across packs are flagged');
DB::table('barcode_admin_sessions')->update(['expires_at'=>now()->subMinute()]);
rejectsBarcode(fn() => $controller->generate(barcodeRequest(['variants'=>$requested])), 'Expired administrator confirmation blocks management');
checkBarcode(!str_contains(json_encode(DB::table('audit_logs')->pluck('payload')->all()),'FixtureOnly123'),'Administrator password never appears in audit history');
try { DB::table('product_barcodes')->insert(['variant_id'=>$issued[1]['variant_id'],'value'=>'DUPLICATE','created_by'=>1,'created_at'=>now(),'updated_at'=>now()]); throw new RuntimeException('Duplicate variant barcode accepted'); }
catch (Illuminate\Database\QueryException $e) { checkBarcode(true,'Database unique constraint prevents a second barcode per variant'); }
try { DB::table('article_variants')->insert(['article_id'=>1,'size_id'=>DB::table('product_sizes')->where('name','40')->value('id'),'colour_id'=>$colourId,'active'=>true,'created_at'=>now(),'updated_at'=>now()]); throw new RuntimeException('Duplicate variant accepted'); }
catch (Illuminate\Database\QueryException $e) { checkBarcode(true,'Database unique constraint prevents duplicate article-size-colour variants'); }
try { DB::table('product_barcodes')->insert(['variant_id'=>DB::table('article_variants')->where('article_id',$created['id'])->value('id'),'value'=>'9009-40-BLK','created_by'=>1,'created_at'=>now(),'updated_at'=>now()]); throw new RuntimeException('Duplicate barcode value accepted'); }
catch (Illuminate\Database\QueryException $e) { checkBarcode(true,'Database unique constraint prevents duplicate barcode values across variants'); }
try { DB::table('article_set_items')->where('id',1)->delete(); throw new RuntimeException('Barcode source deleted'); }
catch (Illuminate\Database\QueryException $e) { checkBarcode(true,'Database foreign key prevents deletion of barcode source rows'); }
$controller->unlock(barcodeRequest(['password'=>'FixtureOnly123']));
DB::table('article_set_items')->insert(['set_template_id'=>1,'size_label'=>'43','colours'=>'BLUE','production_cost'=>500,'unit_price'=>1000]);
$quick = $controller->quickGenerate(barcodeRequest(['article_id'=>1,'size'=>'43','colour'=>'BLUE','audience'=>'girls']))->getData(true);
checkBarcode($quick['value']==='9009-43-BLU' && $quick['audience']==='girls', 'Simple generator registers exact catalogue terms and saves optional boys/girls');
checkBarcode(DB::table('articles')->where('id',1)->value('audience')==='boys', 'Optional boys/girls stays on the chosen variant without overwriting the article');
$again = $controller->quickGenerate(barcodeRequest(['article_id'=>1,'size'=>'43','colour'=>'BLUE']))->getData(true);
checkBarcode($again['value']===$quick['value'] && $again['audience']==='girls', 'Repeated simple generation preserves barcode and optional details when omitted');
rejectsBarcode(fn() => $controller->quickGenerate(barcodeRequest(['article_id'=>1,'size'=>'40','colour'=>'BLUE'])), 'Simple generator rejects colour-size combinations absent from the article');
$masterPrice = DB::table('article_set_items')->where('id',2)->value('unit_price');
rejectsBarcode(fn()=>$controller->saveGenerate(barcodeRequest(['article_code'=>'9009','category'=>'SLIPPON','colour'=>'BLACK/TAN','size'=>'41','price'=>2500,'add_new'=>false])), 'Barcode form rejects price submissions from older clients');
checkBarcode(DB::table('article_set_items')->where('id',2)->value('unit_price')===$masterPrice, 'Removing barcode prices preserves ERP master prices');
DB::table('product_barcodes')->where('value','9009-41-BLK-TAN')->update(['label_price'=>2500]);
checkBarcode(!array_key_exists('selling_price',$service->details('9009-41-BLK-TAN',true)), 'Previously saved label prices remain private even when explicitly requested');
$newBody=['article_code'=>'TEST-NEW-ARTICLE','article_name'=>'New slipper','category'=>'NEW SLIPPER','colour'=>'PURPLE/TAN','size'=>'39','audience'=>'toddlers','add_new'=>true];
rejectsBarcode(fn()=>$controller->saveGenerate(barcodeRequest(array_replace($newBody,['add_new'=>false]))), 'Typed new article requires explicit add-new confirmation');
$newProduct=$controller->saveGenerate(barcodeRequest($newBody))->getData(true);
checkBarcode($newProduct['name']==='New slipper' && $newProduct['colour']==='PURPLE/TAN' && $newProduct['size']==='39' && $newProduct['category']==='NEW SLIPPER' && $newProduct['audience']==='toddlers', 'Typed article/type/size/colour/group are saved in ERP and returned on scan');
$newSource=DB::table('article_set_items as i')->join('article_set_templates as t','t.id','=','i.set_template_id')->join('articles as a','a.id','=','t.article_id')->where('a.code','TEST-NEW-ARTICLE')->select('i.*')->first();
checkBarcode(!(bool)$newSource->price_available && !array_key_exists('selling_price',$service->details($newProduct['value'],true)), 'New unpriced articles do not expose a guessed zero price');
rejectsBarcode(fn()=>App\Services\Accounting\FixedRateService::assertPriced($newSource), 'Unpriced new article size cannot be sold as a free product');
$newCombination=$controller->saveGenerate(barcodeRequest(['article_code'=>'9009','category'=>'SLIPPON','colour'=>'WHITE','size'=>'44','add_new'=>true]))->getData(true);
checkBarcode($newCombination['colour']==='WHITE' && $newCombination['size']==='44' && !array_key_exists('selling_price',$newCombination), 'Explicit new combination is appended without prices or replacement of existing packs');
rejectsBarcode(fn()=>$controller->saveGenerate(barcodeRequest(['article_code'=>'9009','category'=>'RECLASSIFIED','colour'=>'WHITE','size'=>'44','add_new'=>true])), 'Typed type cannot silently overwrite an existing article classification');
rejectsBarcode(fn()=>$controller->saveGenerate(barcodeRequest(['article_code'=>'9009','colour'=>'WHITE','size'=>'44','price'=>-10,'add_new'=>false])), 'Negative optional prices are rejected');
DB::table('barcode_admin_sessions')->update(['expires_at'=>now()->subMinute()]);
// Exercise actual API routes and middleware, rather than trusting controller-only checks.
Schema::create('roles',function($t){$t->id();$t->string('code');$t->string('name');});
Schema::create('permissions',function($t){$t->id();$t->string('code');});
Schema::create('role_permissions',function($t){$t->unsignedBigInteger('role_id');$t->unsignedBigInteger('permission_id');});
Schema::table('users',function($t){$t->unsignedBigInteger('role_id')->nullable();$t->boolean('active')->default(true);$t->string('email')->nullable();$t->unsignedBigInteger('sales_rep_id')->nullable();});
Schema::create('access_tokens',function($t){$t->id();$t->unsignedBigInteger('user_id');$t->string('token_hash');$t->timestamp('expires_at');$t->timestamp('last_used_at')->nullable();});
DB::table('roles')->insert([['id'=>1,'code'=>'administrator','name'=>'Administrator'],['id'=>2,'code'=>'viewer','name'=>'Viewer']]);
DB::table('permissions')->insert([['id'=>1,'code'=>'workspace.view'],['id'=>2,'code'=>'admin.manage']]);
DB::table('role_permissions')->insert([['role_id'=>1,'permission_id'=>1],['role_id'=>1,'permission_id'=>2],['role_id'=>2,'permission_id'=>1]]);
DB::table('users')->where('id',1)->update(['role_id'=>1,'email'=>'fixture-admin@example.test']);
DB::table('users')->insert(['id'=>2,'role_id'=>2,'name'=>'Viewer','email'=>'fixture-viewer@example.test','password'=>Hash::make('ViewerFixtureOnly')]);
foreach (['fixture-token'=>1,'viewer-token'=>2] as $token=>$userId) DB::table('access_tokens')->insert(['user_id'=>$userId,'token_hash'=>hash('sha256',$token),'expires_at'=>now()->addHour()]);
$fixtureLimiter=new Illuminate\Cache\RateLimiter(new Illuminate\Cache\Repository(new Illuminate\Cache\ArrayStore()));
$fixtureLimiter->for('api',fn(Request $request)=>Illuminate\Cache\RateLimiting\Limit::perMinute(120)->by($request->ip()));
$app->instance(Illuminate\Cache\RateLimiter::class,$fixtureLimiter);
$httpKernel=$app->make(Illuminate\Contracts\Http\Kernel::class);
function barcodeHttp(string $method,string $path,?string $token,array $body=[]){
    global $httpKernel;
    $r=Request::create('/api/v1/barcode'.$path,$method,$body);
    $r->headers->set('Accept','application/json');if($token)$r->headers->set('Authorization','Bearer '.$token);
    return $httpKernel->handle($r);
}
checkBarcode(barcodeHttp('GET','/scan?value=9009-40-BLK',null)->getStatusCode()===401,'Actual scan route rejects unauthenticated access');
$scanResponse=barcodeHttp('GET','/scan?value=9009-40-BLK','viewer-token');
if($scanResponse->getStatusCode()!==200)echo $scanResponse->getStatusCode().' '.$scanResponse->getContent().PHP_EOL;
checkBarcode($scanResponse->getStatusCode()===200 && !str_contains($scanResponse->getContent(),'production_cost'),'Actual scan route permits ERP viewers and never returns production cost');
$legacyScan=barcodeHttp('GET','/scan?value=9009-41-BLK-TAN&include_price=1','viewer-token');
checkBarcode($legacyScan->getStatusCode()===200 && !str_contains($legacyScan->getContent(),'price'), 'Actual scan API hides saved prices even with include_price requested');
checkBarcode(barcodeHttp('POST','/unlock','viewer-token',['password'=>'ViewerFixtureOnly'])->getStatusCode()===403,'Actual unlock route rejects non-admin accounts');
checkBarcode(barcodeHttp('POST','/generate','fixture-token',['variants'=>$requested])->getStatusCode()===423,'Actual generation route requires a recent administrator password');
checkBarcode(barcodeHttp('POST','/unlock','fixture-token',['password'=>'FixtureOnly123'])->getStatusCode()===200,'Actual unlock route accepts the current ERP administrator password');
checkBarcode(barcodeHttp('GET','','fixture-token')->getStatusCode()===200,'Actual dashboard route loads after administrator confirmation');
$barcodeTestsComplete = true;
echo "Barcode integration checks complete. No ERP records were accessed.\n";
