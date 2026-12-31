<?php

namespace HataShop\Forms;

use Hata\Forms\Components\Field;
use Hata\Forms\Components\SeoPreview;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Support\Seo\PageMeta;
use Hata\Support\Seo\SiteName;
use Illuminate\Database\Eloquent\Model;

/**
 * What search engines are told of a page instead of the record's own title and text: two fields of a form with their
 * preview, and the head they change. A field left empty leaves the head as it was.
 */
final class SearchTexts
{
    /**
     * @param  string  $text  the field described by when `seo_description` is empty
     * @return list<Field>
     */
    public static function fields(string $text): array
    {
        return [
            SeoPreview::make()->label(false)->description('seo_description', $text),
            TextInput::make('seo_title')->rules(['max:255']),
            Textarea::make('seo_description')->rules(['max:500']),
        ];
    }

    public static function apply(Model $record, PageMeta $meta): void
    {
        $title = trim((string) $record->getAttribute('seo_title'));

        if ($title !== '') {
            $meta->setTitle($title.' - '.SiteName::for((string) $record->getAttribute('locale')))->setOgTitle($title);
        }

        if (filled($record->getAttribute('seo_description'))) {
            $meta->setDescription((string) $record->getAttribute('seo_description'));
        }
    }
}
