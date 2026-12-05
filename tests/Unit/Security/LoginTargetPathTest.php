<?php

namespace App\Tests\Unit\Security;

use App\Security\LoginTargetPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Seuls les chemins internes, hors pages d'authentification, servent de retour après connexion.
 */
class LoginTargetPathTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function pathProvider(): iterable
    {
        yield 'page interne' => ['/macuisine/12', true];
        yield 'avec requête' => ['/macuisine/feed?q=tarte&difficulty=2', true];
        yield 'racine' => ['/', true];
        yield 'URL absolue' => ['https://evil.example/', false];
        yield 'URL sans schéma' => ['//evil.example/', false];
        yield 'antislash' => ['/\\evil.example/', false];
        yield 'chemin relatif' => ['macuisine', false];
        yield 'caractère de contrôle' => ["/macuisine\r\nLocation: x", false];
        yield 'connexion' => ['/login', false];
        yield 'connexion avec requête' => ['/login?_target_path=/x', false];
        yield 'inscription' => ['/register', false];
        yield 'mot de passe oublié' => ['/reset-password/reset/abc', false];
        yield 'préfixe trompeur autorisé' => ['/loginx', true];
    }

    /**
     * @param string $path
     * @param bool $expected
     * @return void
     */
    #[DataProvider('pathProvider')]
    public function testIsSafe(string $path, bool $expected): void
    {
        $this->assertSame($expected, (new LoginTargetPath(new RequestStack()))->isSafe($path));
    }
}
