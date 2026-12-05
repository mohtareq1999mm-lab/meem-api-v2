<?php

namespace Modules\Product\Imports\Sheets;

use Modules\Product\Workbook\ProductWorkbookSchema;

// Parity port of Marvel\Imports\Sheets\TagsSheetImport
// (legacy packages/marvel/src/Imports/Sheets/TagsSheetImport.php lines 1-20).

class TagsSheetImport extends TaxonomySheetImport
{
    protected const SHEET = ProductWorkbookSchema::TAGS;

    protected function slugColumn(): string
    {
        return 'tag_slug';
    }

    protected function queue(string $sku, array $slugs): void
    {
        $this->service->queueTags($sku, $slugs);
    }
}
