<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * Корень сайта ведёт в личный кабинет.
     */
    public function test_the_application_redirects_root_to_dashboard(): void
    {
        $response = $this->get('/');

        $response->assertRedirect(route('dashboard'));
    }

    /**
     * Обработчик устаревшего CSRF-токена ловит только статус 419:
     * обычные ошибки должны отрабатывать штатно.
     */
    public function test_unknown_page_still_returns_404(): void
    {
        $this->get('/no-such-page')->assertNotFound();
    }
}
