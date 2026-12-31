<?php

namespace Tests\Feature\Auth;

use Illuminate\Support\Facades\Route;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Remp\LaravelSso\Contracts\Jwt\Guard;
use Remp\LaravelSso\Contracts\SsoContract;
use Remp\LaravelSso\Http\Middleware\VerifyJwtToken;
use Tests\TestCase;

class LoginCallbackTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', VerifyJwtToken::class])->get('/article', fn () => 'ok');

        $this->mock(SsoContract::class, function (MockInterface $sso) {
            $sso->shouldReceive('introspect')->with('user-jwt')->andReturn([
                'id' => 1,
                'name' => 'Test User',
                'email' => 'user@example.com',
                'scopes' => [],
            ]);
        });
    }

    public static function callbackUrls(): array
    {
        return [
            'NoOtherParam_ShouldRedirectToPlainUrl' => [
                'callbackUrl' => '/article?token=user-jwt',
                'expectedUrl' => '/article',
            ],
            'OtherParams_ShouldBeKept' => [
                'callbackUrl' => '/article?external_id=123&foo=bar&token=user-jwt',
                'expectedUrl' => '/article?external_id=123&foo=bar',
            ],
            'UrlInParam_ShouldStayEncoded' => [
                'callbackUrl' => '/article?url=https%3A%2F%2Fexample.com%2F%3Fa%3D1%26b%3D2&token=user-jwt',
                'expectedUrl' => '/article?url=https%3A%2F%2Fexample.com%2F%3Fa%3D1%26b%3D2',
            ],
        ];
    }

    #[DataProvider('callbackUrls')]
    public function testCallbackRemovesOnlyTokenFromUrl(string $callbackUrl, string $expectedUrl): void
    {
        $this->get($callbackUrl)->assertRedirect($expectedUrl);
    }

    public function testCallbackLogsUserIn(): void
    {
        $this->get('/article?token=user-jwt')->assertSessionHas(Guard::JWT_TOKEN_SESSION, 'user-jwt');
        $this->get('/article')->assertOk();
    }
}
