<?php

namespace App\Services\Catalog;

use App\Models\Shop;
use Generator;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CatalogDownload
{
    public function download(Shop $shop, string $format, bool $template): StreamedResponse
    {
        $filename = $template ? 'product-import-template' : 'products';

        return response()->streamDownload(function () use ($shop, $format, $template): void {
            $rows = $template ? [] : $this->rows($shop);

            if ($format === 'csv') {
                $this->csv($rows);
            } else {
                $this->xlsx($rows);
            }
        }, $filename.'.'.$format, [
            'Content-Type' => $format === 'csv' ? 'text/csv; charset=UTF-8' : CatalogSheet::XLSX_TYPE,
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return Generator<int, list<string>> */
    private function rows(Shop $shop): Generator
    {
        $products = DB::table('products as p')
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->where('p.shop_id', $shop->id)
            ->where('p.status', '<>', 'ARCHIVED')
            ->select('p.id', 'p.slug', 'p.name', 'p.description', 'c.slug as category')
            ->lazyById(100, 'p.id', 'id')
            ->chunk(100);

        foreach ($products as $batch) {
            $variants = DB::table('product_variants as v')
                ->leftJoin('inventories as i', 'i.variant_id', '=', 'v.id')
                ->whereIn('v.product_id', $batch->pluck('id'))
                ->where('v.status', '<>', 'ARCHIVED')
                ->orderBy('v.sku')
                ->get(['v.id', 'v.product_id', 'v.sku', 'v.price', 'i.quantity']);
            $options = DB::table('variant_option_values as vv')
                ->join('product_option_values as ov', 'ov.id', '=', 'vv.option_value_id')
                ->join('product_options as o', 'o.id', '=', 'ov.product_option_id')
                ->join('product_variants as v', 'v.id', '=', 'vv.variant_id')
                ->whereIn('v.product_id', $batch->pluck('id'))
                ->orderBy('o.sort_order')
                ->orderBy('o.name')
                ->get(['vv.variant_id', 'o.name', 'ov.value'])
                ->groupBy('variant_id');

            $variantsByProduct = $variants->groupBy('product_id');
            foreach ($batch as $product) {
                $productCells = [(string) $product->slug, (string) $product->name, (string) $product->category, (string) $product->description];
                $productVariants = $variantsByProduct->get($product->id, collect());
                if ($productVariants->isEmpty()) {
                    yield [...$productCells, '', '', '', ''];
                }

                foreach ($productVariants as $variant) {
                    $values = $options->get($variant->id, collect())->pluck('value', 'name')->all();
                    yield [
                        ...$productCells,
                        (string) $variant->sku,
                        number_format((float) $variant->price, 2, '.', ''),
                        (string) ($variant->quantity ?? 0),
                        $values === [] ? '' : json_encode((object) $values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    ];
                }
            }
        }
    }

    /** @param iterable<list<string>> $rows */
    private function csv(iterable $rows): void
    {
        $output = fopen('php://output', 'wb');
        abort_if($output === false, 500);

        try {
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, CatalogSheet::HEADERS, ',', '"', '', "\r\n");

            foreach ($rows as $row) {
                $safeRow = array_map(CatalogSheet::escapeCsvCell(...), $row);
                fputcsv($output, $safeRow, ',', '"', '', "\r\n");
            }
        } finally {
            fclose($output);
        }
    }

    /** @param iterable<list<string>> $rows */
    private function xlsx(iterable $rows): void
    {
        $writer = new Writer;
        $writer->openToFile('php://output');

        try {
            $writer->addRow(Row::fromValues(CatalogSheet::HEADERS));

            foreach ($rows as $cells) {
                // OpenSpout's fromValues would treat strings beginning with '=' as formulas.
                $writer->addRow(new Row(array_map(fn (string $value) => new StringCell($value, null), $cells)));
            }
        } finally {
            $writer->close();
        }
    }
}
