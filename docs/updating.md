# Updating the CMS

**System → Update** installs a new version of the CMS from a zip. Nothing but a browser is needed: no SSH, no Composer. By hand over FTP works too, see [below](#by-hand).

The page needs its own permission, `cms.update`. After installation only the administrator role has it. Whoever can install an update can run any code on the site, so give it to nobody else without a reason.

> Download the archive only from the [Releases](https://github.com/bh-herbs/universal-cms/releases) page. The file is called `universal-cms-<version>.zip`. "Source code" does not fit: it has no libraries.

## What happens

**While the site is open.** You choose the zip. The browser sends it in parts, so the upload limit of the hosting does not matter. If the connection breaks, choose the same file again and the upload continues. Then the page unpacks the archive next to the site and shows:

- the present and the new version and the SHA-256 of the archive: compare it with the one on the Releases page;
- what stands in the way: an old version, PHP, missing extensions, enabled modules that do not fit the new version, files the site may not change, no space.

The unpacked version already takes all the space and all the files that the update needs, and the CMS tries to create 500 files more. So the limits of the hosting come to light here, while the site works.

**While the site is closed.** After **Install the update** visitors see "The site is being updated" (status 503, search engines come back later), and you see the progress:

1. wait a few seconds until the requests that are already running end;
2. copy the database;
3. replace the files;
4. run the migrations;
5. let the new version finish its work and open the home page and the sign-in page to see that they answer;
6. open the site.

It takes from ten seconds to a few minutes. The work goes in portions of about 5 seconds, so the limit of 30 seconds does not matter. You can reload the page or close it and come back.

## If something goes wrong

Any error brings the previous version back: first the files, then the database. The page of the update shows the reason and a log.

- **You closed the page and did not come back.** If no step has finished for 15 minutes, the next visitor of the site starts the return. If it does not fit into one request, the visitors after them continue it. The time counts from the last finished step, not from the beginning, and only while the site is closed. An upload may take hours.
- **The hosting stopped PHP in the middle.** Copying and replacing continue from the same place. A migration that was cut off is not repeated: nobody knows how much of it was done, so the previous version comes back.
- **The previous version could not come back** in three attempts, for example because the database server does not answer. The site stays closed and the page has the button **Try again**. The previous files are in `storage/app/cms-update/old`, the copy of the database is in `storage/app/cms-update/database`. A copy from MySQL or MariaDB is a usual SQL file: it can be loaded in phpMyAdmin.

What changed in the database while the site was closed is lost in a return. Visitors cannot change anything at that time.

## What is replaced

| | |
|---|---|
| `app`, `bootstrap`, `config`, `resources`, `routes`, `vendor` | replaced as a whole. Changes of your own in these folders are lost: use a module or a theme |
| `modules`, `themes` | those from the archive are replaced, unless the site has a newer version of one. Yours are not touched |
| `lang`, `database`, `public` | what is in the archive is replaced, the rest stays |
| `.env`, `storage`, `public/uploads`, a SQLite database | not touched |
| `.htaccess`, `public/.htaccess` | not touched, because the hosting may keep its settings there. If the new version has another one, it is saved next to it as `.htaccess.new` |

If you have changed files of the CMS or a theme that comes with it, the page lists them before the start. Copy a changed theme under another name before the update.

When other sites share the database with the CMS, a return restores only the tables of the CMS and those whose structure the update has changed.

## The copy of the previous version

After an update the previous files and the copy of the database stay in `storage/app/cms-update`, and only the last ones. When you are sure that everything works, press **Delete the copy**: it takes up space and about 20 000 files. The copy has everything the database has, passwords included in hashed form, and cannot be downloaded from outside.

This is not a replacement for backups of your own: `public/uploads` is not in it.

## By hand

1. Make a copy of the files and of the database.
2. Extract the new version into another folder and copy everything over the site, except `.env`, `storage`, `public/uploads`, `database/database.sqlite` and the `.htaccess` files.
3. Run the migrations with `php artisan migrate --force`. This needs SSH or a cron job.

## For developers

The hook `cms.updated` runs once, in the code of the new version, before the site opens: `fn (string $from, string $to) => ...`. An error in it is written to the log and does not undo the update. Put changes of tables into migrations, not there.

A migration must fit into the time limit of the hosting on its own: only one runs per request. Split long work into several.
