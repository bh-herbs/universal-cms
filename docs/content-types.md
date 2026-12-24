# Content types

The **Content types** module lets the owner of a site describe a new kind of content in the admin panel: an apartment, an event, a member of the staff. No code and no changes to the database structure are needed.

## Create a type

**Site → Content types → New.**

- **Name** and **name of one entry**: Apartments, Apartment.
- **Address**: `/apartments` opens the list, `/apartments/<entry>` opens an entry. An address that is already used by a page, a module or a folder of the site is refused.
- **Key**: used by theme templates and permissions, so it cannot be changed later.
- **Newest entries on the home page**: how many entries of this type the home page of the theme shows, 0 to 12.
- **Fields**: label, kind, hint for the editor, required or not. The order is changed by dragging. Every entry already has a title, an address, a status, a publication date and texts for search engines.

A field marked **Show in lists** appears on the card of an entry in lists and on the home page.

After saving, the type gets its own section in the menu, its own permission (`Entries: Apartments`) and its pages on the site.

Everything else works by itself: published entries are found by the Search module and listed in `/sitemap.xml`, and with the SEO module they get a canonical address, a description and a picture for social networks. The description is the text for search engines or, if it is empty, the beginning of the first long text; the picture is the first picture of the entry.

| Kind | Settings | What a template gets |
|---|---|---|
| Text, multi-line text | | a string |
| Formatted text | | HTML, cleaned the same way as pages and posts |
| Number | unit, digits after the point, smallest and largest value | a number |
| Date | with time or without | a Carbon date |
| Yes or no | | `true` or `false` |
| List of options | the options | the text of the chosen option |
| Picture | | a file from Media: `->url()`, `->alt`, or `null` |
| Gallery | | a collection of files from Media, in the chosen order |
| Link to another entry | what to link to: pages, posts or entries of a type; one or several | an entry with `->title` and `->url()`, or a collection of them |
| Repeating rows | the fields of a row | a collection of rows, each with values by the keys of the fields |

A link to a draft, to an entry with a future date or to a deleted entry gives nothing on the site: only published entries are ever shown. A repeater cannot contain another repeater.

## When a type changes

- **A new field** is empty in the existing entries.
- **The label, the hint and the order** can be changed at any time.
- **The key** of a saved field does not change: templates and data rely on it.
- **A removed field** disappears from the forms, the site and the search, but its data stays in the entries. **Fields and data → Return a hidden field** brings it back, **Delete the data of a hidden field** removes it for good and first shows how many entries have data in it. The key of a hidden field cannot be given to a field of another kind.
- **The kind** is changed with **Fields and data → Change the kind of a field**, and only where values can be carried over:

| From | To |
|---|---|
| Text, multi-line text | each other, formatted text |
| Text | number, date, list of options |
| Number, date, list of options | text, multi-line text |
| List of options | number |
| Number | list of options |
| Picture | gallery and back |

  Before the change the window shows how many values will be carried over and examples of the ones that will not: "by agreement" is not a number. Those values are not lost, they move to a hidden field.
- **Many entries** are updated in portions. The page shows the progress; if it is closed, the work goes on when the page is opened again or with the next run of [cron](hosting.md). The site already reads all entries in the new kind, only filters by this field may miss entries that are still waiting.
- A type that has entries cannot be deleted.

## Several languages

**Give the entries through the API** opens the published entries of the type in the [REST API](api.md). The switch is not a part of an exported file: every site decides for itself.

Texts of an entry, the name of the type, its labels, options and units are translated on the **Translations** pages, see [A site in several languages](languages.md). Numbers, pictures and links are the same in every language. Filters and sorting by a text field use the text of the main language.

Changing the kind of a field changes its translations too. An exported type has no translations.

## Move a type to another site

**Fields and data → Export to a file** saves the description of the type, without entries, in a JSON file. **Import** on the list of types reads it. Before anything is saved, the window shows what will change:

- if the site has no type with this key, the type is created;
- if it has one, its address stays, fields from the file are added or changed, and the fields that are not in the file stay as they are. A field of another kind under the same key is refused.

```json
{
    "format": "universal-cms/content-type",
    "version": 1,
    "key": "apartments",
    "slug": "apartments",
    "title": "Apartments",
    "singular": "Apartment",
    "fields": [
        { "key": "price", "type": "number", "label": "Price", "required": true, "filter": true, "settings": { "unit": "USD" } },
        { "key": "about", "type": "html", "label": "About" }
    ]
}
```

The file goes through the same strict check as the form: a kind of field is one of the registered keys (never a class name), unknown settings are refused, the size is limited to 256 KB and 100 fields.

A module can bring types with it: put such files into `modules/<name>/content-types/`. They are added when the module is enabled. A new version of the module adds new fields and options, and leaves everything the owner has renamed, hidden or added. While the module is enabled, its types cannot be deleted.

## Example: apartments

[examples/apartments.json](examples/apartments.json) describes an apartment with a photo, a price, a floor, a district and a description. Import it on the list of types, add a few entries, and the site has `/apartments`, a page for every apartment and a block with the three newest ones on the home page. To show the cheapest apartments of one district in your own template, see [Lists of entries](#lists-of-entries).

## Templates

A template is looked up from the particular to the general:

```
themes/my-theme/views/entries/apartments/show.blade.php    an entry of this type
themes/my-theme/views/entries/apartments/index.blade.php   the list of this type
themes/my-theme/views/entries/apartments/home.blade.php    the block on the home page
themes/my-theme/views/entries/show.blade.php               any type
```

If the theme has none of them, the built-in template prints all fields that have a value. In a template there are `$entry` (or `$entries`) and `$type`:

```blade
<h1>{{ $entry->title }}</h1>
<p>{{ number_format($entry->field('price')) }} USD</p>
{{ $entry->field('about') }}
```

Always print with `{{ }}`: a formatted text is already cleaned and comes out as HTML, everything else is escaped. `$entry->cover()` is the first picture of the entry, `$entry->summary()` a short description. A field that does not exist or was removed is `null`.

## Lists of entries

`cms_entries()` returns published entries of a type anywhere in a theme or a module:

```blade
@foreach (cms_entries('apartments')->where('district', 'Yunusabad')->where('price', '<', 60000)->orderBy('price')->limit(3)->get() as $flat)
    <a href="{{ $flat->url() }}">{{ $flat->title }}</a>
@endforeach
```

| Method | |
|---|---|
| `where('price', '<', 60000)`, `where('district', 'Yunusabad')`, `whereIn('district', [...])` | conditions; `=`, `!=`, `<`, `<=`, `>`, `>=` |
| `orderBy('price', 'desc')` | newest entries first, if it is not used |
| `limit(3)`, `get()`, `first()`, `count()`, `paginate(12)` | |

Besides `title`, `slug`, `published_at`, `created_at` and `id`, conditions work with the fields that are marked **Use in filters** in the type; links to other entries always work. A field that is not marked finds nothing and leaves a note in the log, so the site does not go down. An option of a list can be named by its text or by its key. If the Content types module is off, the result is empty.

## A new kind of field

A module adds a kind of field with a class:

```php
$hooks->addFilter('content-types.fields', fn (array $types) => [...$types, new ColorField]);
```

```php
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Field as FormField;
use Modules\Content\Field;
use Modules\Content\Fields\FieldType;

class ColorField extends FieldType
{
    public function key(): string { return 'color'; }

    public function label(): string { return __('shop::shop.color'); }

    public function component(string $name, Field $field): FormField
    {
        return ColorPicker::make($name);
    }

    public function clean(mixed $value, Field $field, mixed $old = null): mixed
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/i', $value) ? $value : null;
    }
}
```

`value()` prepares the value for templates, `render()` prints it in the built-in template and must return escaped HTML, `searchText()` gives the text for the site search, `indexColumn()` (`v_string`, `v_number` or `v_date`) lets the owner filter by the field, `settingsRules()` and `settingsForm()` describe the settings of the field, `convertsFrom()` and `convertFrom()` say which kinds can be turned into this one. The database keeps only the key `color`. While the module is disabled, the field is hidden and its data is kept.
