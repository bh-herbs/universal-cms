<?php

namespace Tests\Feature;

use App\Cms\Content\SearchQuery;
use App\Cms\Hooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Blog\Models\Post;
use Modules\Pages\Models\Page;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SearchModuleTest extends TestCase
{
    use RefreshDatabase;

    protected array $modules = ['pages', 'blog', 'search'];

    protected function addPage(string $title, string $body = '', string $status = 'published'): Page
    {
        return Page::query()->create(['title' => $title, 'slug' => 'p-'.uniqid(), 'status' => $status, 'body' => $body]);
    }

    protected function addPost(string $title, string $body = '', array $extra = []): Post
    {
        return Post::query()->create($extra + ['title' => $title, 'slug' => 'b-'.uniqid(), 'status' => 'published', 'body' => $body]);
    }

    public function test_finds_pages_and_posts_in_any_letter_case(): void
    {
        $page = $this->addPage('Контакты', '<p>Наш АДРЕС: улица Навои</p>');
        $post = $this->addPost('Новый адрес магазина');
        $this->addPost('Другая запись');

        $this->get('/search?q='.urlencode('аДрЕс'))
            ->assertOk()
            ->assertSee('Найдено: 2')
            ->assertSee('Наш <mark>АДРЕС</mark>: улица Навои', false)
            ->assertSee('Новый <mark>адрес</mark> магазина', false)
            ->assertSee('href="'.$page->url().'"', false)
            ->assertSee('href="'.$post->url().'"', false)
            ->assertDontSee('Другая запись')
            ->assertSee('content="noindex"', false);
    }

    /** @param  array{0: string, 1: string, 2: bool}  $case  текст, запрос, найдётся ли */
    #[TestWith(['Ещё один ёж', 'еще ЕЖ', true])]
    #[TestWith(['O‘zbekiston yangiliklari', "o'zbekiston", true])]
    #[TestWith(["O'zbekiston yangiliklari", 'oʻzbekiston', true])]
    #[TestWith(['Скидка 100% сегодня', '100%', true])]
    #[TestWith(['Скидка 1000 сумов', '100%', false])]
    #[TestWith(['файл my_file.txt', 'my_file', true])]
    #[TestWith(['файл my-file.txt', 'my_file', false])]
    #[TestWith(['Путь C:\temp', 'c:\temp', true])]
    #[TestWith(['Всё! Готово', 'всё!', true])]
    #[TestWith(['доставка и оплата', 'оплата доставка', true])]
    #[TestWith(['только доставка', 'оплата доставка', false])]
    #[TestWith(['Café', 'cafe', false])]
    public function test_words_are_compared_the_same_way_on_every_database(string $text, string $query, bool $found): void
    {
        $this->addPage($text);

        $response = $this->get('/search?q='.urlencode($query))->assertOk();
        $found ? $response->assertSee('Найдено: 1') : $response->assertSee('ничего не найдено');
    }

    public function test_drafts_and_future_posts_are_not_found(): void
    {
        $this->addPage('Секрет страницы', status: 'draft');
        $this->addPost('Секрет записи', extra: ['status' => 'draft']);
        $this->addPost('Секрет будущего', extra: ['published_at' => now()->addDay()]);

        $this->get('/search?q='.urlencode('секрет'))->assertSee('ничего не найдено');
    }

    public function test_html_markup_is_not_searched_or_printed(): void
    {
        $this->addPage('Разметка', '<p><strong>Жирный</strong> текст</p><p>Рога &amp; копыта</p><p>5 &lt; 7 [form contact]</p>');

        $this->get('/search?q=strong')->assertSee('ничего не найдено');
        $this->get('/search?q='.urlencode('рога & копыта'))->assertSee('Найдено: 1')
            ->assertSee('<mark>Рога</mark> &amp; <mark>копыта</mark>', false)
            ->assertSee('5 &lt; 7', false)
            ->assertDontSee('[form contact]');
    }

    public function test_query_is_escaped(): void
    {
        $this->addPage('Скрипт');

        $this->get('/search?q='.urlencode('"><script>alert(1)</script>'))->assertOk()->assertDontSee('<script>alert(1)', false);
        $this->get('/search?q='.urlencode("' or 1=1 --"))->assertOk()->assertSee('ничего не найдено');
    }

    public function test_strange_queries_do_not_break_the_page(): void
    {
        foreach (['', '?q=', '?q=a', '?q[]=x', '?q=%FF%FE', '?q=%00%00', '?q=...', '?q='.str_repeat('a', 5000), '?q=page&page=999', '?q=page&page[]=1', '?q=page&page=-1'] as $url) {
            $this->get('/search'.$url)->assertOk();
        }
    }

    public function test_title_matches_go_first_then_newer_posts(): void
    {
        $this->addPost('Старая', '<p>ремонт</p>', ['published_at' => '2026-01-01']);
        $this->addPost('Новая', '<p>ремонт</p>', ['published_at' => '2026-02-01']);
        $this->addPage('Ремонт');

        $this->get('/search?q='.urlencode('ремонт'))->assertSeeInOrder(['<mark>Ремонт</mark>', '>Новая<', '>Старая<'], false);
    }

    public function test_results_are_split_into_pages(): void
    {
        foreach (range(1, 12) as $i) {
            $this->addPost("Товар {$i}", extra: ['published_at' => now()->subDays($i)]);
        }

        $this->get('/search?q='.urlencode('товар'))->assertSee('Найдено: 12')->assertSee('</mark> 1<', false)->assertDontSee('</mark> 11<', false)
            ->assertSee('Страница 1 из 2')->assertSee('?q='.urlencode('товар').'&amp;page=2', false);
        $this->get('/search?page=2&q='.urlencode('товар'))->assertSee('</mark> 11<', false)->assertDontSee('</mark> 1<', false);
    }

    public function test_long_text_is_cut_around_the_match(): void
    {
        $this->addPage('Длинная', '<p>'.str_repeat('начало ', 200).'иголка '.str_repeat('конец ', 200).'</p>');

        $html = $this->get('/search?q='.urlencode('иголка'))->getContent();
        preg_match('~<p>(… .*?<mark>иголка</mark>.*? …)</p>~u', $html, $match);
        $this->assertNotEmpty($match);
        $this->assertLessThan(260, mb_strlen(strip_tags($match[1])));
    }

    public function test_other_modules_can_add_results(): void
    {
        app(Hooks::class)->addFilter('search.results', fn (array $results, SearchQuery $query) => [
            ...$results,
            ...($query->matches('Телефон Samsung') ? [['title' => 'Телефон Samsung', 'url' => url('/shop/1'), 'text' => 'В наличии']] : []),
        ]);

        $this->get('/search?q=samsung')->assertSee('Телефон <mark>Samsung</mark>', false)->assertSee('В наличии');
    }

    public function test_search_box_is_in_the_theme_only_with_the_module(): void
    {
        $this->get('/')->assertSee('role="search"', false);
    }

    public function test_number_of_results_from_one_source_is_limited(): void
    {
        foreach (range(1, 5) as $i) {
            $this->addPost("Лимит {$i}");
        }

        $this->assertCount(3, (new SearchQuery('лимит'))->find(Post::query()->published(), ['title', 'body'], 3));
    }
}
