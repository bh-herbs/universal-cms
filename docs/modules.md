# Bundled modules and themes

Pages and Blog are enabled by the installer. The others are switched on in **System → Modules**. All of them can also be installed from a zip: `scripts/build-modules.sh` packs each one into `build/modules/`.

## Forms

Contact and request forms without code: **Content → Forms**.

- Fields: text, email, phone, long text, list, checkbox, consent to data processing with a link to the policy. Any field can be required; the order is changed with arrows or by dragging.
- To show a form, insert the shortcode `[form contact]` into a page or a post, where `contact` is the code of the form, or turn on **Show on the home page**. A shortcode inside a code block stays text.
- Submissions are in **Content → Submissions**; unread ones are counted in the menu. **Export to CSV** makes a file for Excel. Cells that Excel would run as a formula are escaped.
- Notifications go by email (set up **System → Mail** first) and to Telegram: create a bot with @BotFather, enter its token and the chat ID. The token is stored encrypted and never returned to the browser.
- A submission is saved before any notification is sent, and the visitor does not wait for them, even if the mail server or Telegram accepts the connection and stays silent.
- A notification that has not gone out waits for the next attempt: after 5 minutes, 30 minutes, 2, 6 and 24 hours. Only the failed channel is repeated. The state, the error and the time of the next attempt are shown in the submission, where the notifications can also be sent by hand. The attempts are started by [cron](hosting.md#cron) or, without it, by visits to the site. If Telegram received a message but its answer was lost, the message may come twice.
- Spam protection: a hidden field, a minimum time to fill in the form (3 seconds) and a limit of 5 submissions in 10 minutes from one IP address, which can be changed in the settings. Behind Cloudflare or another proxy, [set up the proxy](hosting.md#cloudflare-and-other-proxies) first. The address itself is not stored with the submission.

Permissions: `forms.manage` for the forms, `forms.submissions` for the submissions and the export.

The template is `forms::form`; a theme can replace it with `views/modules/forms/form.blade.php` or style the `cms-form*` classes.

## Content types

Your own kinds of content without code: apartments, events, staff. **Site → Content types**, then a section with entries appears in the menu. See [Content types](content-types.md).

Permissions: `content-types.manage` for the types, `entries.<key>.manage` for the entries of each type.

## SEO

**Site → SEO** and **Site → Redirects**.

- **Links in social networks:** every page gets Open Graph and Twitter card tags. A post uses its cover, title and description; other pages use the default image from the settings.
- **Canonical address:** each page names its main address, so advertising tags in a link do not create duplicates in search engines.
- **robots.txt** is edited in the admin panel. If the site was updated from a version before 0.1.2, the old `public/robots.txt` file is still there and the web server returns it instead. The page shows a warning and a button that deletes the file.
- **Redirects** answer 301 on an old address and count the visits. An old address may include parameters (`/index.php?id=5`), so links from a previous site keep working. Without them, the parameters of the visitor are passed on. Loops and redirects from the admin panel are refused.

Permission: `seo.manage`.

## Search

A `/search` page and, in themes that support it, a search box in the header.

- It looks through published pages, posts and albums. Letter case, `ё` and the kind of apostrophe in Uzbek words do not matter. A result contains every word of the query.
- Matches in titles go first, then newer material. The words are highlighted, ten results per page.
- It works the same on SQLite, MySQL and MariaDB without extra services. Each source gives at most 200 results, to fit into the memory of cheap hosting. For a site with tens of thousands of posts, use an external search service.

The module does not know other modules. To make your content searchable, see [Search](extending.md#search).

## Gallery

Photo albums: **Content → Gallery**.

- Create an album, then upload photos or choose them from Media. The order is changed by dragging, captions are edited right in the list.
- An album opens at `/gallery/<address>`, all albums at `/gallery`. The shortcode `[gallery summer]` puts an album into a page or a post.
- A click opens a photo on the full screen: arrows, Esc and swipes work. Without JavaScript the link just opens the photo.
- **Previews.** If PHP has the GD extension, the module makes copies of 640 and 1600 pixels when a photo is first shown, one per request. The copies have no EXIF, so the place where the photo was taken is not published with them, and the photo is turned the right way up. Without GD, or if a photo does not fit into memory, the original is shown, with its EXIF. By default the original file is not changed: whoever knows its address can still download it with all metadata.
- **Originals without shooting data.** Turn on **Site → Settings → Gallery → Remove shooting data** and the place, time, camera, comments and embedded thumbnails are cut out of JPEG, PNG and WebP files when they are uploaded into an album. The picture is not compressed again, so the quality stays the same and GD is not needed; the rotation and the colour profile are kept. A video or a second picture that a phone appends to the photo is removed as well. If a file cannot be cleaned, it is saved as it is and the admin panel shows a warning. Files already in Media, or uploaded there directly, are not changed.
- The copies are in `public/uploads/gallery-previews`. The folder can be deleted at any time: the copies are made again.

Permission: `gallery.manage`. The templates are `gallery::photos`, `gallery::show`, `gallery::index`; any rule of a theme overrides the built-in styles.

## Themes

Choose a theme in **Site → Settings** and save: the page then shows the fields of that theme. A section without content is not printed. Each theme remembers its own texts, so you can switch back and forth.

- **Landing**: one page for a small business. The first screen, up to three benefits, works (an album), facts and reviews, contacts with a form. The header has only the logo and one button; the links of the main menu move to the footer. Add only real reviews, with the permission of their authors.
- **Corporate**: a list of services, about the company, latest posts, contacts with a form, a menu with submenus and the search box.
- **Default**: a plain blog with pages.

To show a form or an album, put its shortcode into the **Block** field: `[form contact]`, `[gallery works]`. Landing and Corporate follow the light or dark mode of the visitor's device.
