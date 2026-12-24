<?php

namespace App\Cms\Content;

use RuntimeException;

/** Черновик нельзя опубликовать. Текст показываем редактору. */
class DraftProblem extends RuntimeException {}
