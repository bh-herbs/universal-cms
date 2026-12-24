<?php

namespace App\Http\Controllers;

use App\Cms\Update\UpdateProblem;
use App\Cms\Update\Updater;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Принимает архив с новой версией CMS по частям: хостинг не пропустит его целиком. */
class UpdateUploadController
{
    public function __invoke(Request $request, Updater $updater): JsonResponse
    {
        abort_unless((bool) $request->user()?->hasPermission('admin.access') && $request->user()->hasPermission('cms.update'), 403);
        $request->validate(['part' => ['required', 'file'], 'offset' => ['required', 'integer', 'min:0']]);

        try {
            return new JsonResponse(['received' => $updater->receive($request->file('part'), (int) $request->input('offset'))]);
        } catch (UpdateProblem $e) {
            return new JsonResponse(['message' => $e->getMessage()], 422);
        }
    }
}
