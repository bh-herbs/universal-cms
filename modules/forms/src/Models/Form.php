<?php

namespace Modules\Forms\Models;

use App\Cms\Content\Links;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Modules\Forms\Http\Controllers\SubmitController;

class Form extends Model
{
    public const TYPES = ['text', 'email', 'phone', 'textarea', 'select', 'checkbox', 'consent'];

    protected $fillable = [
        'name', 'slug', 'fields', 'submit_label', 'success_message', 'is_active', 'on_home',
        'notify_emails', 'telegram_token', 'telegram_chat_id',
    ];

    protected $hidden = ['telegram_token'];

    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'is_active' => 'boolean',
            'on_home' => 'boolean',
            'telegram_token' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        // Постоянный ключ поля: подпись и порядок можно менять, а старые заявки и выгрузка не съедут.
        static::saving(function (Form $form) {
            $used = [];

            $form->fields = array_values(array_map(function (array $field) use (&$used): array {
                $key = (string) ($field['key'] ?? '');

                if (! preg_match('/^[a-z0-9]{8}$/', $key) || isset($used[$key])) {
                    $key = Str::lower(Str::random(8));
                }

                $used[$key] = true;

                return ['key' => $key] + $field;
            }, $form->fields ?? []));
        });
    }

    /** @return array<string, string> тип поля => название */
    public static function types(): array
    {
        return array_combine(self::TYPES, array_map(fn (string $type) => __("forms::forms.types.{$type}"), self::TYPES));
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    /** @return array<int, array{key: string, type: string, label: string, required: bool, options: array<int, string>, link: ?string}> */
    public function fieldList(): array
    {
        return array_map(fn (array $field) => [
            'key' => $field['key'],
            'type' => $field['type'],
            'label' => (string) $field['label'],
            // Без согласия заявку принимать нельзя, поэтому оно обязательно всегда.
            'required' => $field['type'] === 'consent' || ($field['required'] ?? false),
            'options' => array_values(array_map('strval', $field['options'] ?? [])),
            'link' => filled($field['link'] ?? null) && Links::isSafe($field['link']) ? $field['link'] : null,
        ], $this->fields ?? []);
    }

    /** @return array<string, array<int, mixed>> правила Laravel для присланных значений */
    public function rules(): array
    {
        $rules = [];

        foreach ($this->fieldList() as $field) {
            $rules["fields.{$field['key']}"] = match ($field['type']) {
                'checkbox', 'consent' => $field['required'] ? ['accepted'] : ['nullable', 'boolean'],
                default => [
                    $field['required'] ? 'required' : 'nullable',
                    'string',
                    ...match ($field['type']) {
                        'email' => ['email:rfc', 'max:255'],
                        'phone' => ['regex:/^\+?[0-9 ()\-.]{5,30}$/'],
                        'textarea' => ['max:5000'],
                        'select' => [function (string $attribute, mixed $value, \Closure $fail) use ($field): void {
                            if (! in_array($value, $field['options'], true)) {
                                $fail(__('forms::forms.errors.option'));
                            }
                        }],
                        default => ['max:255'],
                    },
                ],
            };
        }

        return $rules;
    }

    /** @return array<string, string> подписи полей для сообщений об ошибках */
    public function attributeNames(): array
    {
        return array_column(array_map(fn (array $field) => ["fields.{$field['key']}", $field['label']], $this->fieldList()), 1, 0);
    }

    /** @return array<int, string> */
    public function emails(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) $this->notify_emails) ?: [])));
    }

    public function shortcode(): string
    {
        return "[form {$this->slug}]";
    }

    public function render(): string
    {
        return view('forms::form', [
            'form' => $this,
            'fields' => $this->fieldList(),
            'bag' => SubmitController::errorBag($this->slug),
            'stamp' => SubmitController::stamp($this),
        ])->render();
    }
}
