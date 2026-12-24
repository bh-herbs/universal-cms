# REST API

Other programs, such as a mobile app or another site, can read the published content as JSON. The API is read-only and off by default: switch it on in **Settings → Let other programs read the site**.

It gives only what visitors can see: no drafts, no posts dated in the future, no hidden fields. No key is needed, so do not switch it on if copying the content is a concern.

| Address | What it gives |
|---|---|
| `/api/v1` | the list of sections and the languages of the site |
| `/api/v1/pages`, `/api/v1/pages/{slug}` | pages |
| `/api/v1/posts`, `/api/v1/posts/{slug}` | blog posts, new ones first |
| `/api/v1/entries/{type}`, `/api/v1/entries/{type}/{slug}` | entries of a [content type](content-types.md) by its key, if **Give the entries through the API** is on for the type |
| `/api/v1/menus`, `/api/v1/menus/{location}` | menus: `main`, `footer` and others |

## Parameters

| Parameter | Meaning |
|---|---|
| `lang` | a language of the site, for example `uz`. The main language by default. Only what is translated is given |
| `page` | number of the page, from 1 |
| `per_page` | from 1 to 100, 20 by default |

## Answers

A list:

```json
{
  "data": [
    {"id": 7, "title": "Two rooms, Registan street", "slug": "two-rooms", "url": "https://example.com/flats/two-rooms",
     "published_at": "2026-12-20T08:00:00+00:00", "updated_at": "2026-12-21T10:15:00+00:00", "fields": {"price": 55000}}
  ],
  "meta": {"lang": "en", "page": 1, "per_page": 20, "total": 1, "pages": 1},
  "links": {"next": null, "previous": null}
}
```

A list of entries has only the fields marked **Show in lists**; one entry has all of them. One page, post or entry also has `meta_title`, `meta_description` and `languages`, its addresses in other languages. Pages and posts have `body`.

Values of fields: a number, a text and a switch are given as they are; a formatted text is clean HTML; a date is `2027-03-01` and a date with time is `2027-01-02T18:30:00` by the clock of the site; an option is `{"value", "label"}`; a picture is `{"url", "alt"}`; a link to another entry is `{"id", "title", "slug", "url"}`, or a list of them; a repeater is a list of objects. An empty field is `null`, an empty list is `[]`. Shortcodes such as `[form contact]` stay in the HTML as text.

An error has a stable `code` and a text for people:

```json
{"error": {"code": "not_found", "message": "There is nothing at this address, or it is not published in this language."}}
```

| Status | Code |
|---|---|
| 404 | `not_found`, `api_off` |
| 405 | `read_only` |
| 422 | `unknown_language`, `bad_parameter` |
| 429 | `too_many_requests`, see the `Retry-After` header |

The limit is 120 requests a minute from one address; it can be changed in the settings. Every answer has an `ETag`: send it back in `If-None-Match` and get a short `304` if nothing has changed. Scripts of other sites may read the API (`Access-Control-Allow-Origin: *`).

New fields may be added to the answers of `v1`; existing ones keep their names and meaning.

## For developers

A module adds a section with the `api.resources` filter:

```php
use App\Cms\Api\ApiResource;

$hooks->addFilter('api.resources', fn (array $resources) => $resources + [
    'products' => new ApiResource(
        fn () => Product::query()->published()->latest('published_at'),
        fn (Product $product, bool $full) => ['id' => $product->id, 'title' => $product->title, 'url' => $product->url()]
            + ($full ? ['body' => (string) $product->body] : []),
    ),
]);
```

The query must return only published records: the API does not check this itself. One record is found by its `slug`; models without `whereAddress()` pass a third argument, `fn (Builder $query, string $key) => $query->where('code', $key)`. A [kind of field](content-types.md#a-new-kind-of-field) with a complex value needs its own `forApi()` method.
