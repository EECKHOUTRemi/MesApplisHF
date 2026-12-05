<?php

namespace App\Tests\Functional;

use App\Entity\MaCuisine\Recipe;
use App\Entity\User;
use App\Tests\Captcha\FakeTurnstileResponseFactory;

/**
 * Après connexion (ou inscription puis connexion), l'utilisateur revient sur la page
 * qu'il consultait ou qu'il voulait ouvrir, et jamais vers un autre site.
 */
class LoginRedirectTest extends AppWebTestCase
{
    /**
     * @param User $user
     * @param string $password
     * @return string Chemin de la page atteinte après la connexion
     */
    private function submitLogin(User $user, string $password = 'motdepasse'): string
    {
        $this->client->submitForm('Se connecter', [
            '_username' => $user->getEmail(),
            '_password' => $password,
        ]);
        $this->assertResponseRedirects();

        return (string) parse_url((string) $this->client->getResponse()->headers->get('Location'), PHP_URL_PATH);
    }

    public function testProtectedPageIsReopenedAfterLogin(): void
    {
        $user = $this->createUser();

        // Accès refusé : Symfony mémorise la page demandée puis envoie vers /login.
        $this->client->request('GET', '/macuisine/mine');
        $this->client->followRedirect();

        $this->assertSame('/macuisine/mine', $this->submitLogin($user));
    }

    public function testLoginLinkReturnsToTheCurrentPage(): void
    {
        $user = $this->createUser();
        $recipe = (new Recipe())
            ->setAuthor($this->createUser())
            ->setName(substr('retour-' . bin2hex(random_bytes(6)), 0, 30))
            ->setDescription('Recette de test du retour après connexion.')
            ->setCreatedAt(new \DateTimeImmutable());
        $this->em()->persist($recipe);
        $this->em()->flush();
        $recipePath = '/macuisine/' . $recipe->getId();

        $crawler = $this->client->request('GET', $recipePath);
        $this->client->click($crawler->filter('#mainNavbar')->selectLink('Se connecter')->link());

        $this->assertSame($recipePath, $this->submitLogin($user));
    }

    public function testMonPoidsPresentationLeadsToMonPoidsAfterLogin(): void
    {
        $user = $this->createUser();

        $crawler = $this->client->request('GET', '/discover/monpoids');
        $this->client->click($crawler->filter('#brochureNavbar')->selectLink('Se connecter')->link());

        $this->assertSame('/monpoids', $this->submitLogin($user));
    }

    public function testTargetIsKeptThroughRegistration(): void
    {
        $email = uniqid('retour.', true) . '@test.local';

        $this->client->request('GET', '/register?_target_path=' . urlencode('/macuisine/feed'));
        $this->client->submitForm("S'inscrire", [
            'registration_form[email]' => $email,
            'registration_form[username]' => uniqid('retour.', true),
            'registration_form[plainPassword]' => 'MotDePasse123',
            'registration_form[captcha]' => FakeTurnstileResponseFactory::VALID_TOKEN,
        ]);
        $this->assertResponseRedirects('/login');

        // Simule le clic sur le lien de vérification reçu par e-mail.
        $user = $this->em()->getRepository(User::class)->findOneBy(['email' => $email]);
        $this->assertNotNull($user);
        $user->setIsVerified(true);
        $this->em()->flush();

        $this->client->followRedirect();
        $this->assertSame('/macuisine/feed', $this->submitLogin($user, 'MotDePasse123'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeTargetProvider(): iterable
    {
        yield 'URL absolue' => ['https://evil.example/piege'];
        yield 'URL sans schéma' => ['//evil.example/piege'];
        yield 'antislash' => ['/\\evil.example/piege'];
        yield 'page de connexion' => ['/login'];
    }

    /**
     * @param string $target
     * @return void
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unsafeTargetProvider')]
    public function testUnsafeTargetIsIgnored(string $target): void
    {
        $user = $this->createUser();

        $this->client->request('GET', '/login?_target_path=' . urlencode($target));

        // Repli sur la page par défaut (default_target_path).
        $this->assertSame('/macuisine', $this->submitLogin($user));
    }
}
