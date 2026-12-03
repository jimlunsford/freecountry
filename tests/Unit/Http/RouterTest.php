<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Http;

use FreeCountry\Http\MatchStatus;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Http\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testMatchesAnExactPath(): void
    {
        $router = new Router();
        $router->get('/town', self::handler('town'));

        $match = $router->match('GET', '/town');

        self::assertSame(MatchStatus::Found, $match->status);
        self::assertSame('town', $match->respond(new Request('GET', '/town'))->body);
    }

    public function testPathsMustMatchExactly(): void
    {
        $router = new Router();
        $router->get('/town', self::handler('town'));

        self::assertSame(MatchStatus::NotFound, $router->match('GET', '/town/')->status);
        self::assertSame(MatchStatus::NotFound, $router->match('GET', '/townhall')->status);
        self::assertSame(MatchStatus::NotFound, $router->match('GET', '/old/town')->status);
    }

    public function testDotsInAPatternAreLiteral(): void
    {
        $router = new Router();
        $router->get('/robots.txt', self::handler('robots'));

        self::assertSame(MatchStatus::Found, $router->match('GET', '/robots.txt')->status);
        self::assertSame(MatchStatus::NotFound, $router->match('GET', '/robotsXtxt')->status);
    }

    public function testPassesNamedParameters(): void
    {
        $router = new Router();
        $router->get('/players/{id:\d+}/gear/{slot}', self::handler('gear'));

        $match = $router->match('GET', '/players/42/gear/head');

        self::assertSame(MatchStatus::Found, $match->status);
        self::assertSame(['id' => '42', 'slot' => 'head'], $match->params);
    }

    public function testAParameterStopsAtASlash(): void
    {
        $router = new Router();
        $router->get('/places/{name}', self::handler('place'));

        self::assertSame(MatchStatus::NotFound, $router->match('GET', '/places/a/b')->status);
    }

    public function testAConstraintMustMatch(): void
    {
        $router = new Router();
        $router->get('/players/{id:\d+}', self::handler('player'));

        self::assertSame(MatchStatus::NotFound, $router->match('GET', '/players/abc')->status);
    }

    public function testParametersAreUrlDecoded(): void
    {
        $router = new Router();
        $router->get('/places/{name}', self::handler('place'));

        self::assertSame(['name' => 'main street'], $router->match('GET', '/places/main%20street')->params);
    }

    public function testTheHandlerGetsTheParameters(): void
    {
        $router = new Router();
        $router->get('/players/{id:\d+}', static fn (Request $request, array $params): Response => Response::text(
            'player ' . (is_string($params['id'] ?? null) ? $params['id'] : ''),
        ));

        $response = $router->match('GET', '/players/7')->respond(new Request('GET', '/players/7'));

        self::assertSame('player 7', $response->body);
    }

    public function testAnUnknownPathIsNotFound(): void
    {
        self::assertSame(MatchStatus::NotFound, (new Router())->match('GET', '/nowhere')->status);
    }

    public function testAWrongMethodListsTheAllowedOnes(): void
    {
        $router = new Router();
        $router->get('/rest', self::handler('rest'));
        $router->post('/rest', self::handler('rested'));
        $router->get('/other', self::handler('other'));

        $match = $router->match('DELETE', '/rest');

        self::assertSame(MatchStatus::MethodNotAllowed, $match->status);
        self::assertSame(['GET', 'POST', 'HEAD'], $match->allowedMethods);
    }

    public function testHeadUsesTheGetRoute(): void
    {
        $router = new Router();
        $router->get('/town', self::handler('town'));

        self::assertSame(MatchStatus::Found, $router->match('HEAD', '/town')->status);
    }

    public function testMethodsAreCaseInsensitive(): void
    {
        $router = new Router();
        $router->add('post', '/rest', self::handler('rest'));

        self::assertSame(MatchStatus::Found, $router->match('POST', '/rest')->status);
    }

    public function testTheSamePathCanHaveOneHandlerPerMethod(): void
    {
        $router = new Router();
        $router->get('/rest', self::handler('get'));
        $router->post('/rest', self::handler('post'));

        self::assertSame('post', $router->match('POST', '/rest')->respond(new Request('POST', '/rest'))->body);
    }

    public function testADuplicateRouteIsAMistake(): void
    {
        $router = new Router();
        $router->get('/town', self::handler('one'));

        $this->expectException(\LogicException::class);

        $router->get('/town', self::handler('two'));
    }

    public function testAPatternMustStartWithASlash(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new Router())->get('town', self::handler('town'));
    }

    public function testANotFoundMatchCannotRespond(): void
    {
        $this->expectException(\LogicException::class);

        (new Router())->match('GET', '/nowhere')->respond(new Request('GET', '/nowhere'));
    }

    private static function handler(string $body): \Closure
    {
        return static fn (): Response => Response::text($body);
    }
}
