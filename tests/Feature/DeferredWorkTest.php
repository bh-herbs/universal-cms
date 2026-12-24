<?php

namespace Tests\Feature;

use App\Http\Middleware\AnswerBeforeDeferredWork;
use Illuminate\Http\Request;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/**
 * Apache с mod_php не отпускает посетителя, пока работает скрипт. Поэтому ответ, после которого остались задачи,
 * должен сообщить свою длину и закрыть соединение. Время ответа проверяет scripts/test-hosting.sh.
 */
class DeferredWorkTest extends TestCase
{
    protected function answer(Response $response, bool $deferred = true, string $method = 'GET'): Response
    {
        $this->app->instance(DeferredCallbackCollection::class, new DeferredCallbackCollection);

        return (new AnswerBeforeDeferredWork)->handle(Request::create('/', $method), function () use ($response, $deferred) {
            if ($deferred) {
                defer(fn () => null);
            }

            return $response;
        });
    }

    public function test_answer_with_work_left_tells_its_length(): void
    {
        $headers = $this->answer(new Response('Привет'))->headers;

        $this->assertSame((string) strlen('Привет'), $headers->get('Content-Length'), 'Длина считается в байтах');
        $this->assertSame('close', $headers->get('Connection'));
    }

    public function test_other_answers_are_not_changed(): void
    {
        $answers = [
            'нет задач' => $this->answer(new Response('Привет'), deferred: false),
            'HEAD' => $this->answer(new Response('Привет'), method: 'HEAD'),
            'поток' => $this->answer(new StreamedResponse(fn () => print 'часть')),
            '304' => $this->answer(new Response(status: 304)),
        ];

        foreach ($answers as $case => $answer) {
            $this->assertFalse($answer->headers->has('Content-Length'), $case);
            $this->assertFalse($answer->headers->has('Connection'), $case);
        }
    }
}
