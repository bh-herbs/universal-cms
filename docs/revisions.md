# History, drafts and scheduled publishing

They work for pages, posts, entries of your own content types and their translations. Nothing needs to be switched on.

## History

Every save that changes something leaves a version: who made it, when, and which fields changed. Open an entry and press **History**. The list compares any two versions: removed words are struck through, added ones are highlighted.

**Restore this version** brings the content back. The status and the publication date stay as they are now, so restoring never publishes a hidden page and never takes a page off the site. Restoring adds a version too, so it can be undone. Two things may stay as they are, and the site says so:

- the address, if another entry uses it now;
- a field of a content type, if its kind has changed since.

A translation has its own history. A deleted translation can be brought back from it, as a draft.

**Settings → Versions to keep** sets how many versions each entry keeps in each language (50 by default, up to 500). The oldest are deleted when a new one is saved. Deleting an entry deletes its history.

After an update from a version without history, the first change of an entry also stores what was there before.

## Drafts

**Save as a draft** on a published entry keeps your changes next to the published version. Visitors, search, `sitemap.xml` and the API go on with the published one. An entry has at most one draft in each language, shared by all editors.

**Preview** shows the draft in the theme of the site. The address works only for signed-in users who may edit the entry.

**Publish** replaces the published version with the draft; the previous version stays in the history. If the published version was changed after the draft had been made, the draft page warns about it.

## Publish later

**Publish later** saves the form as a draft and publishes it at the chosen time, by the clock of the site (**Settings → Time zone**). With [cron](hosting.md#cron) it happens within a minute. Without cron the first visit after this time publishes the draft: that visitor still sees the old page, the next one sees the new page.

If the draft cannot be published, for example because its address is taken by then, the published version stays, the time is cleared, and the reason is shown on the page of the entry.

## For developers

Use the trait `App\Cms\Content\HasRevisions` in a model that has `status` and `slug` columns, together with `Translatable`:

```php
use HasRevisions, Translatable;

public function revisable(): array        // fields of a version: column => label
{
    return ['title' => __('shop::shop.title'), 'slug' => __('shop::shop.slug'), 'body' => __('shop::shop.body'), 'status' => __('shop::shop.status')];
}

public function revisionPermission(): string   // who sees the preview
{
    return 'shop.manage';
}

public function previewResponse(): Response    // the page of the site
{
    return response()->view('shop::show', ['product' => $this]);
}
```

In the Filament resource add `'history' => ProductHistory::route('/{record}/history/{locale?}')`, where `ProductHistory` extends `App\Cms\Filament\HistoryPage`, and use the traits `EditsDraft` and `HasHistory` on the edit page: `...$this->draftActions(), ...$this->historyActions()` in `getHeaderActions()`.
