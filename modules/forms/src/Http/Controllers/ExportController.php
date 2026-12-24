<?php

namespace Modules\Forms\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Forms\Models\Form;
use Modules\Forms\Models\Submission;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Выгрузка заявок в CSV. Строки читаются и отдаются частями, поэтому память не зависит от числа заявок.
 */
class ExportController
{
    protected const CHUNK = 200;

    public function __invoke(Request $request, Form $form): StreamedResponse
    {
        abort_unless($request->user()?->hasPermission('admin.access') && $request->user()->hasPermission('forms.submissions'), 403);

        $columns = $this->columns($form);
        // Excel делит строку на ячейки по разделителю своего языка: в русском и узбекском это точка с запятой.
        $separator = app()->getLocale() === 'en' ? ',' : ';';

        return response()->streamDownload(function () use ($form, $columns, $separator): void {
            $output = fopen('php://output', 'w');
            // Без этой метки Excel читает файл не в UTF-8.
            fwrite($output, "\xEF\xBB\xBF");

            $write = fn (array $row) => fputcsv($output, array_map(self::cell(...), $row), $separator, '"', '');
            $write([__('forms::forms.submissions.date'), ...array_values($columns), __('forms::forms.submissions.page')]);

            foreach ($form->submissions()->lazyById(self::CHUNK) as $submission) {
                $values = [];

                foreach ($submission->data as $item) {
                    $values[$item['key']] = $this->value($item);
                }

                $write([
                    $submission->created_at->toImmutable()->setTimezone(cms_timezone())->format('Y-m-d H:i:s'),
                    ...array_map(fn (string $key) => $values[$key] ?? '', array_map('strval', array_keys($columns))),
                    (string) $submission->page_url,
                ]);
            }

            fclose($output);
        }, $form->slug.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Защита от CSV-инъекции: Excel выполняет ячейку, которая начинается с =, +, -, @ или табуляции, как формулу.
     * Апостроф впереди заставляет показать её как текст.
     */
    public static function cell(string $value): string
    {
        return preg_match('/^[\s\x00]*[=+\-@]|^[\t\r\n]/', $value) ? "'".$value : $value;
    }

    /** @return array<string, string> ключ поля => подпись: поля формы, затем те, что из неё уже удалили */
    protected function columns(Form $form): array
    {
        $columns = array_column($form->fieldList(), 'label', 'key');

        foreach (Submission::query()->whereBelongsTo($form)->select(['id', 'data'])->lazyById(self::CHUNK) as $submission) {
            $columns += array_column($submission->data, 'label', 'key');
        }

        return $columns;
    }

    /** @param  array{type: string, value: string}  $item */
    protected function value(array $item): string
    {
        return in_array($item['type'], ['checkbox', 'consent'], true)
            ? ($item['value'] === '1' ? __('forms::forms.yes') : __('forms::forms.no'))
            : $item['value'];
    }
}
