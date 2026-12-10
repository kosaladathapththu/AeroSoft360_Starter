<?php

namespace App\Services\Inventory;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class BarcodeCatalogueService
{
    public static function normalize(string $value): string
    {
        return strtoupper(trim(preg_replace('/\s+/', ' ', $value)));
    }

    public static function colours(?string $value): array
    {
        // A slash belongs to a combined colour (BLACK/TAN), never a list separator.
        return array_values(array_unique(array_filter(array_map([self::class, 'normalize'], preg_split('/[,;\r\n]+/', $value ?? '')))));
    }

    public function ready(): void
    {
        abort_unless(Schema::hasTable('product_barcodes'), 503, 'Barcode setup is pending. Apply the reviewed barcode migration first.');
    }

    /** Read-only view of actual size rows; never builds an article-wide Cartesian product. */
    public function candidates(?int $articleId = null): array
    {
        $this->ready();
        $query = DB::table('article_set_items as i')
            ->join('article_set_templates as t', 't.id', '=', 'i.set_template_id')
            ->join('articles as a', 'a.id', '=', 't.article_id')
            ->where('t.status', 'active');
        if ($articleId !== null) $query->where('a.id', $articleId);
        $rows = $query->select('i.*', 'a.id as article_id', 'a.code as article_code', 'a.name as article_name',
            'a.category', 'a.audience', 'a.status as article_status', 't.name as set_name')->orderBy('a.code')->orderBy('i.sort_order')->get();
        $registered = DB::table('article_variants as v')->join('product_sizes as s', 's.id', '=', 'v.size_id')
            ->join('product_colours as c', 'c.id', '=', 'v.colour_id')->leftJoin('product_barcodes as b', 'b.variant_id', '=', 'v.id')
            ->select('v.id', 'v.article_id', 'v.active', 's.normalized_name as size', 'c.normalized_name as colour', 'c.code as colour_code', 'b.value as barcode')->get()
            ->keyBy(fn($v) => $v->article_id.'|'.$v->size.'|'.$v->colour);
        $sizes = DB::table('product_sizes')->get()->keyBy('normalized_name');
        $colours = DB::table('product_colours')->get()->keyBy('normalized_name');
        $found = [];
        foreach ($rows as $row) {
            $size = self::normalize($row->size_label);
            $available = self::colours($row->colours);
            foreach ($available ?: [''] as $colour) {
                $key = $row->article_id.'|'.$size.'|'.$colour;
                if (!isset($found[$key])) {
                    $v = $registered->get($key);
                    $found[$key] = [
                        'key' => $key, 'article_id' => $row->article_id, 'article_code' => $row->article_code,
                        'article_name' => $row->article_name, 'category' => $row->category, 'audience' => $row->audience,
                        'size' => $size, 'colour' => $colour, 'source_ids' => [], 'prices' => [], 'costs' => [],
                        'variant_id' => $v?->id, 'barcode' => $v?->barcode, 'colour_code' => $v?->colour_code ?? $colours->get($colour)?->code,
                        'eligible' => $row->article_status === 'active' && $size !== '' && $colour !== '' &&
                            (bool) $sizes->get($size)?->active && (bool) $colours->get($colour)?->active && (!$v || $v->active),
                        'issue' => $colour === '' ? 'Colour not configured' : ($size === '' ? 'Size not configured' : null),
                    ];
                }
                $found[$key]['source_ids'][] = $row->id;
                $found[$key]['prices'][] = $row->unit_price;
                $found[$key]['costs'][] = $row->production_cost;
            }
        }
        foreach ($found as &$candidate) {
            $money = fn($value) => $value === null ? null : number_format((float)$value, 2, '.', '');
            $candidate['prices'] = array_values(array_unique(array_map($money, $candidate['prices']), SORT_STRING));
            $candidate['costs'] = array_values(array_unique(array_map($money, $candidate['costs']), SORT_STRING));
            $candidate['price_conflict'] = count($candidate['prices']) > 1 || count($candidate['costs']) > 1;
            if ($candidate['price_conflict']) { $candidate['eligible'] = false; $candidate['issue'] = 'Conflicting catalogue prices/costs; review source packs'; }
            if (!$candidate['eligible'] && !$candidate['issue']) $candidate['issue'] = 'Register active size/colour or reactivate the article/variant';
        }
        return array_values($found);
    }

    public function issue(array $requested, int $userId, bool $issueBarcodes = true, ?string $audience = null): array
    {
        $this->ready();
        return DB::transaction(function () use ($requested, $userId, $issueBarcodes, $audience) {
            $articleIds = array_values(array_unique(array_column($requested, 'article_id')));
            sort($articleIds);
            DB::table('articles')->whereIn('id', $articleIds)->orderBy('id')->lockForUpdate()->get();
            // Also serialize edits/imports of the source size rows.
            DB::table('article_set_items')->whereIn('set_template_id', DB::table('article_set_templates')->whereIn('article_id', $articleIds)->select('id'))->orderBy('id')->lockForUpdate()->get();
            $candidates = [];
            foreach ($articleIds as $id) foreach ($this->candidates((int) $id) as $row) $candidates[$row['key']] = $row;
            $result = [];
            foreach ($requested as $request) {
                $key = $request['article_id'].'|'.self::normalize($request['size']).'|'.self::normalize($request['colour']);
                $row = $candidates[$key] ?? null;
                if (!$row || !$row['eligible']) throw ValidationException::withMessages(['variants' => $row['issue'] ?? 'Invalid size and colour combination.']);
                $size = DB::table('product_sizes')->where('normalized_name', $row['size'])->lockForUpdate()->first();
                $colour = DB::table('product_colours')->where('normalized_name', $row['colour'])->lockForUpdate()->first();
                abort_unless($size?->active && $colour?->active, 422, 'Size or colour was deactivated; refresh the catalogue.');
                $variant = DB::table('article_variants')->where(['article_id' => $row['article_id'], 'size_id' => $size->id, 'colour_id' => $colour->id])->first();
                $variantId = $variant?->id ?? DB::table('article_variants')->insertGetId([
                    'article_id' => $row['article_id'], 'size_id' => $size->id, 'colour_id' => $colour->id, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($audience !== null) {
                    DB::table('article_variants')->where('id', $variantId)->update(['audience' => $audience, 'updated_at' => now()]);
                    $this->audit('barcode.variant_audience', $variantId, ['audience' => $audience, 'user_id' => $userId]);
                }
                foreach ($row['source_ids'] as $sourceId) DB::table('article_variant_sources')->updateOrInsert(['variant_id' => $variantId, 'set_item_id' => $sourceId]);
                $barcode = DB::table('product_barcodes')->where('variant_id', $variantId)->first();
                $value = null;
                if (!$barcode && $issueBarcodes) {
                    // Escape delimiters reversibly: prevents A-B/C and A/B-C collisions.
                    $encode = fn($part) => str_replace('-', '%2D', rawurlencode($part));
                    $value = $encode($row['article_code']).'-'.$encode($row['size']).'-'.$colour->code;
                    abort_if(strlen($value) > 160, 422, 'Barcode value is too long.');
                    abort_if(DB::table('product_barcodes')->where('value', $value)->exists(), 422, 'Barcode collision. Existing barcode preserved; review the colour code.');
                    DB::table('product_barcodes')->insert(['variant_id' => $variantId, 'value' => $value, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
                    $this->audit('barcode.issued', $variantId, ['value' => $value, 'user_id' => $userId]);
                }
                $result[] = ['variant_id' => $variantId, 'value' => $barcode?->value ?? $value];
            }
            return $result;
        }, 3);
    }

    public function details(string $value, bool $includePrice = false): array
    {
        $row = DB::table('product_barcodes as b')->join('article_variants as v', 'v.id', '=', 'b.variant_id')
            ->join('articles as a', 'a.id', '=', 'v.article_id')->join('product_sizes as s', 's.id', '=', 'v.size_id')
            ->join('product_colours as c', 'c.id', '=', 'v.colour_id')->where('b.value', $value)
            ->select('b.id as barcode_id', 'b.value', 'v.id as variant_id', 'v.active', 'a.status as article_status', 'a.code as article_number',
                'a.name', 'a.category', DB::raw('COALESCE(v.audience, a.audience) as audience'), 's.name as size', 'c.name as colour', 's.active as size_active', 'c.active as colour_active', 'b.label_price')->first();
        abort_unless($row, 404, 'Barcode not found.');
        $details = (array) $row;
        $hasActiveSource = DB::table('article_variant_sources as x')->join('article_set_items as i', 'i.id', '=', 'x.set_item_id')
            ->join('article_set_templates as t', 't.id', '=', 'i.set_template_id')->where('x.variant_id', $row->variant_id)->where('t.status', 'active')->exists();
        $details['active'] = (bool)$row->active && (bool)$row->size_active && (bool)$row->colour_active && $hasActiveSource;
        unset($details['size_active'], $details['colour_active'], $details['label_price']);
        // Barcode lookup never exposes prices, including requests from older clients.
        return $details;
    }

    public function audit(string $event, int $id, array $payload): void
    {
        DB::table('audit_logs')->insert(['event' => $event, 'entity_type' => 'barcode_catalogue', 'entity_id' => $id, 'payload' => json_encode($payload), 'created_at' => now()]);
    }

    /** Used by legacy editors and imports before they alter a registered source row. */
    public static function protectSource(int $itemId, ?array $replacement): void
    {
        if (!Schema::hasTable('article_variant_sources')) return;
        $links = DB::table('article_variant_sources as x')->join('article_variants as v', 'v.id', '=', 'x.variant_id')
            ->join('product_sizes as s', 's.id', '=', 'v.size_id')->join('product_colours as c', 'c.id', '=', 'v.colour_id')
            ->where('x.set_item_id', $itemId)->select('s.normalized_name as size', 'c.normalized_name as colour')->get();
        foreach ($links as $link) {
            abort_unless($replacement && self::normalize($replacement['size_label']) === $link->size &&
                in_array($link->colour, self::colours($replacement['colours'] ?? null), true), 422,
                'This catalogue row has permanent barcode variants. Retain its size and colours; deactivate the article or variant instead.');
        }
    }
}
