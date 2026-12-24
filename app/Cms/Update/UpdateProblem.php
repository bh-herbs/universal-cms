<?php

namespace App\Cms\Update;

use RuntimeException;

/** Обновление нельзя продолжить. Текст показываем администратору. */
class UpdateProblem extends RuntimeException {}
