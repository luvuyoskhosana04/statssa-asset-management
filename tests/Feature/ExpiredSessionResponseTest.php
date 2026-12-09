<?php

namespace Tests\Feature;

use App\Exceptions\Handler;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Tests\TestCase;

class ExpiredSessionResponseTest extends TestCase
{
    public function test_json_expired_session_returns_an_error_without_redirecting_to_a_full_page(): void
    {
        $request = Request::create('/hardware/bulkcheckout/session', 'POST', server: ['HTTP_ACCEPT' => 'application/json']);
        $response = app(Handler::class)->render($request, new TokenMismatchException);

        $this->assertSame(419, $response->getStatusCode());
        $this->assertSame('error', $response->getData(true)['status']);
        $this->assertSame(trans('general.token_expired'), $response->getData(true)['messages']);
        $this->assertFalse($response->headers->has('Location'));
        $this->assertStringNotContainsString('<html', $response->getContent());
    }

    public function test_livewire_expired_session_returns_419_even_without_a_json_accept_header(): void
    {
        $request = Request::create('/livewire/update', 'POST', server: ['HTTP_X_LIVEWIRE' => '']);
        $response = app(Handler::class)->render($request, new TokenMismatchException);

        $this->assertSame(419, $response->getStatusCode());
        $this->assertStringContainsString('application/json', $response->headers->get('Content-Type'));
        $this->assertFalse($response->headers->has('Location'));
    }

    public function test_regular_form_expiry_keeps_the_existing_redirect_and_flash_message(): void
    {
        $request = Request::create('/hardware/bulkcheckout', 'POST');
        $response = app(Handler::class)->render($request, new TokenMismatchException);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(trans('general.token_expired'), session('error'));
    }
}
