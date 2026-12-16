<?php

namespace App\Http\Controllers\Api;

use App\Services\Inventory\BarcodeCatalogueService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

final class BarcodeController
{
    private BarcodeCatalogueService $catalogue;
    public function __construct() { $this->catalogue = new BarcodeCatalogueService(); }

    private function admin(Request $r): void
    {
        $this->catalogue->ready();
        abort_unless(in_array('admin.manage', $r->attributes->get('permissions', []), true), 403, 'Administrator access required.');
        abort_unless(DB::table('barcode_admin_sessions')->where('token_hash', hash('sha256', $r->bearerToken() ?? ''))
            ->where('user_id', $r->attributes->get('auth_user')->id)->where('expires_at', '>', now())->exists(), 423, 'Confirm your administrator password to manage barcodes.');
    }

    public function unlock(Request $r)
    {
        $this->catalogue->ready();
        $d = $r->validate(['password' => 'required|string|max:255']);
        $user = DB::table('users')->find($r->attributes->get('auth_user')->id);
        abort_unless($user && Hash::check($d['password'], $user->password), 422, 'Administrator password is incorrect.');
        $expires = now()->addMinutes(20);
        DB::table('barcode_admin_sessions')->where('expires_at', '<=', now())->delete();
        DB::table('barcode_admin_sessions')->updateOrInsert(['token_hash' => hash('sha256', $r->bearerToken()), 'user_id' => $user->id], ['expires_at' => $expires]);
        return response()->json(['expires_at' => $expires->toIso8601String()]);
    }

    public function lock(Request $r)
    {
        $this->catalogue->ready();
        DB::table('barcode_admin_sessions')->where('token_hash', hash('sha256', $r->bearerToken() ?? ''))->delete();
        return response()->json(['message' => 'Barcode management locked.']);
    }

    public function index(Request $r)
    {
        $this->catalogue->ready();
        $isAdmin = in_array('admin.manage', $r->attributes->get('permissions', []), true);
        $unlocked = $isAdmin && DB::table('barcode_admin_sessions')->where('token_hash', hash('sha256', $r->bearerToken() ?? ''))->where('expires_at', '>', now())->exists();
        if (!$unlocked) return response()->json(['unlocked' => false]);
        $candidates = $this->catalogue->candidates();
        $articles = DB::table('articles')->orderBy('code')->get();
        $sets = DB::table('article_set_templates')->orderBy('id')->get();
        $items = DB::table('article_set_items')->orderBy('sort_order')->get()->groupBy('set_template_id');
        foreach ($sets as $set) $set->items = $items->get($set->id, collect())->values();
        $sets = $sets->groupBy('article_id');
        foreach ($articles as $article) $article->sets = $sets->get($article->id, collect())->values();
        $permanentArticles=\Illuminate\Support\Facades\Schema::hasTable('article_barcodes')?DB::table('article_barcodes')->orderBy('id')->get():collect();
        foreach($permanentArticles as $permanent) if(!$articles->contains(fn($a)=>strtoupper(trim($a->code))===$permanent->article_key)) {
            $articles->push((object)['id'=>-(int)$permanent->id,'code'=>$permanent->article_code,'name'=>$permanent->article_code,'category'=>'','audience'=>$permanent->audience,'status'=>'active','sets'=>[]]);
        }
        $permanentColours=\Illuminate\Support\Facades\Schema::hasTable('article_colour_barcodes')?DB::table('article_colour_barcodes')->orderBy('id')->get():collect();
        foreach($permanentColours as $permanent)if(!$articles->contains(fn($a)=>strtoupper(trim($a->code))===$permanent->article_key))$articles->push((object)['id'=>-100000-(int)$permanent->id,'code'=>$permanent->article_code,'name'=>$permanent->article_code,'category'=>'','audience'=>null,'status'=>'active','sets'=>[]]);
        $issued = DB::table('product_barcodes as b')->join('article_variants as v', 'v.id', '=', 'b.variant_id')
            ->join('articles as a', 'a.id', '=', 'v.article_id')->join('product_sizes as s', 's.id', '=', 'v.size_id')
            ->join('product_colours as c', 'c.id', '=', 'v.colour_id')->select('b.id', 'b.value', 'v.id as variant_id', 'v.active', 'a.code as article_number', 's.name as size', 'c.name as colour')->orderByDesc('b.id')->get();
        return response()->json(['unlocked' => true, 'registration'=>(new \App\Services\Inventory\BarcodeRegistrationService())->status(), 'articles' => $articles, 'candidates' => $candidates, 'variant_labels'=>\Illuminate\Support\Facades\Schema::hasTable('variant_label_barcodes') ? DB::table('variant_label_barcodes')->get() : [], 'article_barcodes'=>$permanentArticles, 'article_colour_barcodes'=>$permanentColours,
            'sizes' => DB::table('product_sizes')->orderBy('name')->get(), 'colours' => DB::table('product_colours')->orderBy('name')->get(),
            'categories' => DB::table('catalog_terms')->where('kind', 'category')->where('active', true)->pluck('name')->merge($articles->pluck('category'))->filter()->unique()->values(),
            'issued' => $issued, 'history' => DB::table('barcode_print_jobs as j')->leftJoin('users as u', 'u.id', '=', 'j.created_by')
                ->select('j.*', 'u.name as user_name')->orderByDesc('j.id')->limit(100)->get()]);
    }

    public function scan(Request $r)
    {
        $this->catalogue->ready();
        $d = $r->validate(['value' => 'required|string|max:160', 'include_price' => 'nullable|boolean']);
        if(preg_match('/^AS26[VLG]/',trim($d['value']))) {
            $table=str_starts_with(trim($d['value']),'AS26V')?'variant_label_barcodes':'gender_label_barcodes';
            abort_unless(\Illuminate\Support\Facades\Schema::hasTable($table),503,'Register all supplied barcodes on this ERP installation first.');
        }
        $details=(new \App\Services\Inventory\StockBarcodeLookup())->find($d['value']);
        $article=DB::table('articles')->where('code',$details['article_number'])->first();
        $details['stock_quantity']=$article && \Illuminate\Support\Facades\Schema::hasTable('finished_goods_stock') ? (float)DB::table('finished_goods_stock')->where('article_id',$article->id)->sum('quantity') : 0;
        return response()->json($details);
    }

    public function registerLabels(Request $r)
    {
        $this->admin($r);
        $result=(new \App\Services\Inventory\BarcodeRegistrationService())->register();
        $this->catalogue->audit('barcode.supplied_register_installed',0,['user_id'=>$r->attributes->get('auth_user')->id]+$result);
        return response()->json($result);
    }

    public function term(Request $r)
    {
        $this->admin($r);
        $d = $r->validate(['kind' => 'required|in:size,colour', 'id' => 'nullable|integer', 'name' => 'required|string|max:80',
            'code' => 'nullable|string|max:30|regex:/^[A-Z0-9]+(?:-[A-Z0-9]+)*$/', 'active' => 'required|boolean']);
        $table = $d['kind'] === 'size' ? 'product_sizes' : 'product_colours';
        return DB::transaction(function () use ($d, $table, $r) {
            $name = BarcodeCatalogueService::normalize($d['name']);
            abort_if($name === '' || preg_match('/[,;\r\n]/', $name), 422, 'Enter one nonempty size or colour. Combined colours may contain a slash.');
            $id = $d['id'] ?? null;
            $old = $id ? DB::table($table)->where('id', $id)->lockForUpdate()->first() : null;
            if ($id) abort_unless($old, 404);
            abort_if(DB::table($table)->where('normalized_name', $name)->when($id, fn($q) => $q->where('id', '!=', $id))->exists(), 422, 'This size or colour already exists.');
            $values = ['name' => $name, 'normalized_name' => $name, 'active' => $d['active'], 'updated_at' => now()];
            if ($table === 'product_colours') {
                abort_unless(!empty($d['code']), 422, 'A standardized colour code is required.');
                abort_if(DB::table($table)->where('code', $d['code'])->when($id, fn($q) => $q->where('id', '!=', $id))->exists(), 422, 'Colour code already exists.');
                $values['code'] = $d['code'];
            }
            // Names are identity mappings to legacy text: never silently break them.
            if ($old) abort_if($old->normalized_name !== $name || ($table === 'product_colours' && $old->code !== $d['code']), 422, 'Registered names and codes are permanent. Add a new entry instead.');
            if ($id) DB::table($table)->where('id', $id)->update($values);
            else $id = DB::table($table)->insertGetId($values + ['created_at' => now()]);
            $this->catalogue->audit('barcode.term_saved', $id, ['kind' => $d['kind'], 'values' => $values, 'user_id' => $r->attributes->get('auth_user')->id]);
            return response()->json(['id' => $id]);
        });
    }

    public function article(Request $r, ?int $id = null)
    {
        $this->admin($r);
        $d = $r->validate(['code' => ['required', 'string', 'max:30', Rule::unique('articles', 'code')->ignore($id)],
            'name' => 'required|string|max:160', 'category' => 'required|string|max:80',
            'audience' => 'nullable|in:boys,girls,men,women,unisex', 'status' => 'required|in:active,inactive',
            'expected_updated_at' => 'nullable|string', 'sets' => 'required|array|min:1',
            'sets.*.name' => 'required|string|max:100', 'sets.*.items' => 'required|array|min:1',
            'sets.*.items.*.size_label' => 'required|string|max:30',
            'sets.*.items.*.production_cost' => 'required|numeric|min:0', 'sets.*.items.*.unit_price' => 'required|numeric|min:0',
            'sets.*.items.*.colours' => 'required|string|max:255']);
        return DB::transaction(function () use ($r, $d, $id) {
            if ($id) {
                $old = DB::table('articles')->where('id', $id)->lockForUpdate()->first();
                abort_unless($old, 404);
                abort_if((string)$old->updated_at !== ($d['expected_updated_at'] ?? ''), 409, 'Article changed. Refresh before editing.');
            }
            foreach ($d['sets'] as $set) foreach ($set['items'] as $item) {
                $size = BarcodeCatalogueService::normalize($item['size_label'] ?? '');
                abort_if($size === '', 422, 'Every size row needs a size.');
                DB::table('product_sizes')->insertOrIgnore(['name' => $size, 'normalized_name' => $size, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
                if (!$id) abort_unless(DB::table('product_sizes')->where('normalized_name', $size)->where('active', true)->exists(), 422, 'Reactivate the selected size before creating this article.');
                $colours = BarcodeCatalogueService::colours($item['colours']);
                abort_unless(count($colours), 422, 'Select at least one colour per size.');
                foreach ($colours as $colour) abort_unless(DB::table('product_colours')->where('normalized_name', $colour)->when(!$id, fn($q) => $q->where('active', true))->exists(), 422,
                    "Register the colour {$colour} in Sizes & colours before saving.");
            }
            // Reuse the original ERP validation, tables, quantities and price snapshot rules.
            $sales = new SalesController();
            $response = $id ? $sales->updateArticle($r, $id) : $sales->storeArticle($r);
            $articleId = $id ?? $response->getData()->id;
            DB::table('articles')->where('id', $articleId)->update(['audience' => $d['audience'] ?? null, 'status' => $d['status']]);
            DB::table('catalog_terms')->insertOrIgnore(['kind' => 'category', 'name' => $d['category'], 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            $candidates = $this->catalogue->candidates($articleId);
            foreach ($candidates as $candidate) abort_if($candidate['price_conflict'], 422, 'The same size and colour has conflicting prices or costs across packs. Resolve the source rows before saving.');
            $eligible = array_filter($candidates, fn($row) => $row['eligible']);
            if ($eligible) $this->catalogue->issue(array_map(fn($row) => ['article_id' => $articleId, 'size' => $row['size'], 'colour' => $row['colour']], array_values($eligible)), $r->attributes->get('auth_user')->id, false);
            $this->catalogue->audit('barcode.article_saved', $articleId, ['user_id' => $r->attributes->get('auth_user')->id, 'changes' => $d, 'previous_article' => $old ?? null]);
            return response()->json(['id' => $articleId], $id ? 200 : 201);
        });
    }

    public function generate(Request $r)
    {
        $this->admin($r);
        $d = $r->validate(['variants' => 'required|array|min:1|max:500', 'variants.*.article_id' => 'required|integer|exists:articles,id',
            'variants.*.size' => 'required|string|max:80', 'variants.*.colour' => 'required|string|max:80']);
        return response()->json(['barcodes' => $this->catalogue->issue($d['variants'], $r->attributes->get('auth_user')->id)]);
    }

    public function quickGenerate(Request $r)
    {
        $this->admin($r);
        $d = $r->validate(['article_id' => 'required|integer|exists:articles,id', 'size' => 'required|string|max:80',
            'colour' => 'required|string|max:80', 'audience' => 'nullable|string|max:20']);
        return DB::transaction(function () use ($d, $r) {
            DB::table('articles')->where('id', $d['article_id'])->lockForUpdate()->first();
            $size = BarcodeCatalogueService::normalize($d['size']);
            $colour = BarcodeCatalogueService::normalize($d['colour']);
            $candidate = collect($this->catalogue->candidates($d['article_id']))->first(fn($row) => $row['size'] === $size && $row['colour'] === $colour);
            abort_unless($candidate && $size !== '' && $colour !== '', 422, 'This colour and size are not available for the selected article.');
            abort_if($candidate['price_conflict'], 422, 'This size and colour has conflicting catalogue prices or costs. Please review the article first.');
            // Register only the exact existing catalogue values selected by the user.
            // No article-wide combinations or edits to existing master data are inferred.
            DB::table('product_sizes')->insertOrIgnore(['name' => $size, 'normalized_name' => $size, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            if (!DB::table('product_colours')->where('normalized_name', $colour)->exists()) {
                $codes = ['BLACK'=>'BLK','BROWN'=>'BRN','BLUE'=>'BLU','WHITE'=>'WHT','GREEN'=>'GRN','GRAY'=>'GRY','GREY'=>'GREY','RED'=>'RED','TAN'=>'TAN','BEIGE'=>'BEIGE','ORANGE'=>'ORG','PINK'=>'PNK'];
                $code = implode('-', array_map(fn($part) => $codes[trim($part)] ?? trim(preg_replace('/[^A-Z0-9]+/', '-', trim($part)), '-'), explode('/', $colour)));
                if ($code === '' || strlen($code) > 30 || DB::table('product_colours')->where('code', $code)->exists()) $code = 'C-'.strtoupper(substr(hash('sha256', $colour), 0, 12));
                abort_if(DB::table('product_colours')->where('code', $code)->exists(), 422, 'Colour code collision. Contact the administrator.');
                DB::table('product_colours')->insert(['name' => $colour, 'normalized_name' => $colour, 'code' => $code, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
            $issued = $this->catalogue->issue([['article_id'=>$d['article_id'],'size'=>$size,'colour'=>$colour]], $r->attributes->get('auth_user')->id, true, $d['audience'] ?? null);
            return response()->json($this->catalogue->details($issued[0]['value']));
        }, 3);
    }

    public function saveGenerate(Request $r)
    {
        $this->admin($r);
        if ($r->boolean('variant_labels')) {
            $r->validate(['article_code'=>'required|string|max:30','size'=>'required|string|max:30','colour'=>'required|string|max:80','price'=>'prohibited']);
            $existing=(new \App\Services\Inventory\VariantLabelBarcodeService())->find($r->input('article_code'),$r->input('size'),$r->input('colour'));
            if($existing)return response()->json($existing);
        }
        $articleRegister=new \App\Services\Inventory\ArticleBarcodeService();
        $colourRegister=new \App\Services\Inventory\ArticleColourBarcodeService();
        if(!$r->boolean('variant_labels') && $colourRegister->hasArticle((string)$r->input('article_code',''))){
            $permanentColour=$colourRegister->find((string)$r->input('article_code',''),(string)$r->input('colour',''));
            abort_unless($permanentColour,422,'Select one of this article\'s registered colours. Existing printed barcode values are preserved.');
            return response()->json($colourRegister->details($permanentColour));
        }
        $permanent=$articleRegister->find((string)$r->input('article_code',''));
        if($permanent && !$r->boolean('variant_labels'))return response()->json($articleRegister->details($permanent));
        $d = $r->validate(['article_code'=>'required|string|max:30', 'article_name'=>'nullable|string|max:160',
            'category'=>'nullable|string|max:80', 'colour'=>['required','string','max:80','regex:/^[^,;|\r\n]+$/'], 'size'=>['required','string','max:30','regex:/^[^,;|\r\n]+$/'],
            'audience'=>'nullable|string|max:20', 'price'=>'prohibited', 'add_new'=>'required|boolean']);
        return DB::transaction(function () use ($d, $r) {
            $code = trim($d['article_code']);
            $size = BarcodeCatalogueService::normalize($d['size']);
            $colour = BarcodeCatalogueService::normalize($d['colour']);
            abort_if($code === '' || $size === '' || $colour === '' || count(BarcodeCatalogueService::colours($colour)) !== 1, 422, 'Enter one article, one size and one colour. A combined colour may include a slash.');
            $article = DB::table('articles')->where('code', $code)->lockForUpdate()->first();
            $createdArticle = false;
            if (!$article) {
                abort_unless($d['add_new'], 422, 'Select Add new values to save this new article.');
                $category = trim($d['category'] ?? '');
                abort_if($category === '' || strtoupper($category) === 'UNCATEGORIZED', 422, 'Enter a type for the new article.');
                $articleId = DB::table('articles')->insertGetId(['code'=>$code,'name'=>trim($d['article_name'] ?? '') ?: $code,
                    'category'=>$category,'set_name'=>'Individual sizes','pieces_per_set'=>1,'selling_price'=>0,
                    'commission_rate'=>0,'status'=>'active','created_at'=>now(),'updated_at'=>now()]);
                $article = DB::table('articles')->find($articleId);
                DB::table('catalog_terms')->insertOrIgnore(['kind'=>'category','name'=>$category,'active'=>true,'created_at'=>now(),'updated_at'=>now()]);
                $createdArticle = true;
            } else {
                abort_unless($article->status === 'active', 422, 'This article is inactive. Reactivate it in the product master first.');
                abort_if(!empty($d['category']) && BarcodeCatalogueService::normalize($d['category']) !== BarcodeCatalogueService::normalize($article->category), 422, 'This article already has a different type. Its existing master data was preserved.');
            }
            $candidate = collect($this->catalogue->candidates((int)$article->id))->first(fn($row) => $row['size'] === $size && $row['colour'] === $colour);
            if (!$candidate) {
                abort_unless($d['add_new'], 422, 'This colour/size combination is new. Select Add new values to add it to this article.');
                // A dedicated single-size source preserves all existing size packs and prices.
                $templateName = 'Barcode '.substr(hash('sha256', $size.'|'.$colour), 0, 20);
                $template = DB::table('article_set_templates')->where('article_id', $article->id)->where('name', $templateName)->first();
                abort_if($template, 422, 'This combination has an inactive catalogue source. Review it before adding again.');
                $templateId = DB::table('article_set_templates')->insertGetId(['article_id'=>$article->id,'name'=>$templateName,'status'=>'active','created_at'=>now(),'updated_at'=>now()]);
                $price = null;
                $sizeSources = DB::table('article_set_items as i')->join('article_set_templates as t','t.id','=','i.set_template_id')
                    ->where('t.article_id',$article->id)->where('t.status','active')->whereRaw('UPPER(TRIM(i.size_label)) = ?',[$size])->select('i.*')->get();
                $knownPrices = $sizeSources->filter(fn($row)=>(bool)$row->price_available)->pluck('unit_price')->unique()->values();
                if ($price === null && $knownPrices->count() === 1) $price = $knownPrices->first();
                $costs = $sizeSources->pluck('production_cost')->unique()->values();
                DB::table('article_set_items')->insert(['set_template_id'=>$templateId,'size_label'=>$size,'item_code'=>$code,'colours'=>$colour,
                    'production_cost'=>$costs->count()===1 ? $costs->first() : null,'quantity'=>1,'unit_price'=>$price ?? 0,'price_available'=>$price !== null,
                    'sort_order'=>0,'price_source'=>'Barcode entry','price_updated_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
                $this->catalogue->audit('barcode.catalogue_addition', (int)$article->id, ['new_article'=>$createdArticle,'size'=>$size,'colour'=>$colour,'user_id'=>$r->attributes->get('auth_user')->id]);
            }
            if($r->boolean('variant_labels')) return response()->json((new \App\Services\Inventory\VariantLabelBarcodeService())->issue($code,$size,$colour,(int)$r->attributes->get('auth_user')->id));
            $quick = clone $r;
            $quick->merge(['article_id'=>(int)$article->id,'size'=>$size,'colour'=>$colour]);
            $product = $this->quickGenerate($quick)->getData(true);
            return response()->json($this->catalogue->details($product['value']));
        }, 3);
    }

    public function variantPrintJob(Request $r)
    {
        $this->admin($r);
        $d=$r->validate(['request_key'=>'required|uuid','variant_label_barcode_id'=>'required|integer|exists:variant_label_barcodes,id',
            'quantity'=>'required|integer|min:1|max:1000','output'=>'required|in:print,pdf','width'=>'required|numeric|min:30|max:210','height'=>'required|numeric|min:25|max:297']);
        return DB::transaction(function()use($d,$r){
            $user=(int)$r->attributes->get('auth_user')->id;
            DB::table('users')->where('id',$user)->lockForUpdate()->first();
            $hash=hash('sha256',json_encode($d));
            $job=DB::table('barcode_print_jobs')->where('request_key',$d['request_key'])->first();
            if($job)abort_unless($job->payload_hash===$hash && (int)$job->created_by===$user,409,'Print reference already used.');
            if(!$job){
                $row=DB::table('variant_label_barcodes')->find($d['variant_label_barcode_id']);
                $details=(new \App\Services\Inventory\VariantLabelBarcodeService())->scan($row->value);
                $id=DB::table('barcode_print_jobs')->insertGetId(['request_key'=>$d['request_key'],'payload_hash'=>$hash,'created_by'=>$user,
                    'output'=>$d['output'],'settings'=>json_encode(['width'=>$d['width'],'height'=>$d['height'],'show_price'=>false]),'label_count'=>$d['quantity'],'created_at'=>now()]);
                DB::table('variant_label_print_items')->insert(['print_job_id'=>$id,'variant_label_barcode_id'=>$row->id,'quantity'=>$d['quantity'],'snapshot'=>json_encode($details)]);
                $this->catalogue->audit('barcode.variant_output_prepared',$id,['user_id'=>$user,'value'=>$row->value]);
            }else $id=$job->id;
            return response()->json(['id'=>$id,'items'=>DB::table('variant_label_print_items')->where('print_job_id',$id)->get()->map(fn($item)=>['quantity'=>$item->quantity,'snapshot'=>json_decode($item->snapshot,true)])]);
        });
    }

    public function articlePrintJob(Request $r)
    {
        $this->admin($r);
        $isColour=$r->filled('article_colour_barcode_id');
        $key=$isColour?'article_colour_barcode_id':'article_barcode_id';
        $records=$isColour?'article_colour_barcodes':'article_barcodes';
        $jobs=$isColour?'article_colour_barcode_print_jobs':'article_barcode_print_jobs';
        $service=$isColour?new \App\Services\Inventory\ArticleColourBarcodeService():new \App\Services\Inventory\ArticleBarcodeService();
        $d=$r->validate(['request_key'=>'required|uuid',$key=>'required|integer|exists:'.$records.',id',
            'quantity'=>'required|integer|min:1|max:1000','output'=>'required|in:print,pdf','width'=>'required|numeric|min:30|max:210','height'=>'required|numeric|min:25|max:297']);
        return DB::transaction(function()use($d,$r,$key,$records,$jobs,$service){
            $userId=(int)$r->attributes->get('auth_user')->id;
            DB::table('users')->where('id',$userId)->lockForUpdate()->first();
            $hash=hash('sha256',json_encode($d));
            $old=DB::table($jobs)->where('request_key',$d['request_key'])->first();
            if($old){abort_unless(hash_equals($old->payload_hash,$hash)&&(int)$old->created_by===$userId,409,'Print reference already used.');return response()->json(['id'=>$old->id,'items'=>[['quantity'=>(int)$old->quantity,'snapshot'=>json_decode($old->snapshot,true)]]]);}
            $record=DB::table($records)->find($d[$key]);
            $details=$service->details($record);
            abort_unless($details['active'],422,'This article is inactive. Its permanent barcode is preserved.');
            $id=DB::table($jobs)->insertGetId(['request_key'=>$d['request_key'],'payload_hash'=>$hash,$key=>$record->id,
                'created_by'=>$userId,'quantity'=>$d['quantity'],'output'=>$d['output'],'settings'=>json_encode(['width'=>$d['width'],'height'=>$d['height']]),'snapshot'=>json_encode($details),'created_at'=>now()]);
            $this->catalogue->audit('barcode.article_output_prepared',$id,['article_code'=>$record->article_code,'user_id'=>$userId]);
            return response()->json(['id'=>$id,'items'=>[['quantity'=>$d['quantity'],'snapshot'=>$details]]]);
        });
    }

    public function variant(Request $r, int $id)
    {
        $this->admin($r);
        $d = $r->validate(['active' => 'required|boolean']);
        return DB::transaction(function () use ($d, $id, $r) {
            abort_unless(DB::table('article_variants')->where('id', $id)->lockForUpdate()->first(), 404);
            DB::table('article_variants')->where('id', $id)->update($d + ['updated_at' => now()]);
            $this->catalogue->audit('barcode.variant_status', $id, $d + ['user_id' => $r->attributes->get('auth_user')->id]);
            return response()->json(['message' => 'Variant updated.']);
        });
    }

    public function printJob(Request $r)
    {
        $this->admin($r);
        $d = $r->validate(['request_key' => 'required|uuid', 'output' => 'required|in:print,pdf',
            'width' => 'required|numeric|min:30|max:210', 'height' => 'required|numeric|min:25|max:297', 'show_price' => 'required|boolean',
            'items' => 'required|array|min:1|max:500', 'items.*.barcode_id' => 'required|integer|distinct|exists:product_barcodes,id',
            'items.*.quantity' => 'required|integer|min:1|max:1000']);
        $d['show_price'] = false;
        abort_if(array_sum(array_column($d['items'], 'quantity')) > 2000, 422, 'Maximum 2,000 labels per job.');
        return DB::transaction(function () use ($d, $r) {
            DB::table('users')->where('id', $r->attributes->get('auth_user')->id)->lockForUpdate()->first();
            $hash = hash('sha256', json_encode($d));
            $old = DB::table('barcode_print_jobs')->where('request_key', $d['request_key'])->first();
            if ($old) {
                abort_unless(hash_equals($old->payload_hash, $hash) && (int)$old->created_by === (int)$r->attributes->get('auth_user')->id, 409, 'Print reference already used.');
                return response()->json(['id' => $old->id, 'items' => DB::table('barcode_print_job_items')->where('print_job_id', $old->id)->get()->map(fn($i) => ['quantity' => $i->quantity, 'snapshot' => json_decode($i->snapshot, true)])]);
            }
            $settings = array_intersect_key($d, array_flip(['width', 'height', 'show_price']));
            $job = DB::table('barcode_print_jobs')->insertGetId(['request_key' => $d['request_key'], 'payload_hash' => $hash,
                'created_by' => $r->attributes->get('auth_user')->id, 'output' => $d['output'], 'settings' => json_encode($settings),
                'label_count' => array_sum(array_column($d['items'], 'quantity')), 'created_at' => now()]);
            $items = [];
            foreach ($d['items'] as $item) {
                $barcode = DB::table('product_barcodes')->find($item['barcode_id']);
                $details = $this->catalogue->details($barcode->value, $d['show_price']);
                abort_unless($details['active'] && $details['article_status'] === 'active', 422, 'Inactive products cannot be printed.');
                DB::table('barcode_print_job_items')->insert(['print_job_id' => $job, 'barcode_id' => $barcode->id, 'quantity' => $item['quantity'], 'snapshot' => json_encode($details)]);
                $items[] = ['quantity' => $item['quantity'], 'snapshot' => $details];
            }
            $this->catalogue->audit('barcode.output_prepared', $job, ['output' => $d['output'], 'user_id' => $r->attributes->get('auth_user')->id]);
            return response()->json(['id' => $job, 'items' => $items]);
        });
    }

    public function history(Request $r, int $id)
    {
        $this->admin($r);
        $job = DB::table('barcode_print_jobs')->find($id);
        abort_unless($job, 404);
        return response()->json(['job' => $job, 'items' => DB::table('barcode_print_job_items')->where('print_job_id', $id)->get()
            ->map(fn($i) => ['barcode_id' => $i->barcode_id, 'quantity' => $i->quantity, 'snapshot' => json_decode($i->snapshot, true)])]);
    }
}
