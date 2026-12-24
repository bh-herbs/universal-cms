<?php

namespace App\Http\Controllers;

use App\Cms\Alternates;
use App\Cms\Locales;
use App\Models\Revision;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Черновик или прежняя версия так, как они выглядели бы на сайте. Видит только тот, кто может их править. */
class PreviewController
{
    public function __invoke(Request $request, int $revision, Locales $locales): Response
    {
        if (! $request->user()) {
            return redirect()->guest('/admin/login');
        }

        $revision = Revision::query()->find($revision);
        $record = $revision?->record();
        abort_unless($record && $request->user()->hasPermission('admin.access') && $request->user()->hasPermission($record->revisionPermission()), 404);

        return $locales->within($revision->locale ?: $locales->default(), function () use ($record, $revision): Response {
            app(Alternates::class)->set([]);
            $response = $record->withRevision($revision)->previewResponse();
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('X-Robots-Tag', 'noindex');

            return $response;
        });
    }
}
