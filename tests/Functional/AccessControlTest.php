<?php

namespace App\Tests\Functional;

use App\Entity\MaCuisine\Recipe;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Vérifie les règles d'accès : anonymes redirigés vers /login pour tout ce qui écrit en base
 * ou dépend de l'utilisateur (et pour tout MonPoids), pages en lecture seule publiques,
 * pages admin interdites aux utilisateurs simples et accessibles aux admins.
 */
class AccessControlTest extends AppWebTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function protectedPathProvider(): iterable
    {
        yield 'profil' => ['/profil'];
        yield 'paramètres' => ['/settings'];
        yield 'MaCuisine mes recettes' => ['/macuisine/mine'];
        yield 'MaCuisine nouvelle recette' => ['/macuisine/new'];
        yield 'MaCuisine mes favoris' => ['/macuisine/favorite/index'];
        yield 'amis' => ['/friends'];
        yield 'MonPoids accueil' => ['/monpoids'];
        yield 'MonPoids IMC' => ['/monpoids/bmi'];
        yield 'MonPoids nouvel IMC' => ['/monpoids/bmi/new'];
        yield 'MonPoids mensurations' => ['/monpoids/measurement'];
        yield 'MonPoids nouvelle mensuration' => ['/monpoids/measurement/new'];
    }

    /**
     * @param string $path
     * @return void
     */
    #[DataProvider('protectedPathProvider')]
    public function testAnonymousIsRedirectedToLogin(string $path): void
    {
        $this->client->request('GET', $path);

        $this->assertResponseRedirects();
        $location = $this->client->getResponse()->headers->get('Location');
        $this->assertStringContainsString('/login', (string) $location);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function publicReadOnlyPathProvider(): iterable
    {
        yield 'MaCuisine accueil' => ['/macuisine'];
        yield 'MaCuisine recettes' => ['/macuisine/feed'];
        yield 'MaCuisine autocomplete ingrédients' => ['/macuisine/ajax/ingredients?term=a'];
    }

    /**
     * @param string $path
     * @return void
     */
    #[DataProvider('publicReadOnlyPathProvider')]
    public function testReadOnlyPagesArePublic(string $path): void
    {
        $this->client->request('GET', $path);

        $this->assertResponseIsSuccessful();
    }

    public function testAnonymousCanReadARecipeButNotChangeIt(): void
    {
        $recipe = $this->createRecipe();
        $path = '/macuisine/' . $recipe->getId();

        $this->client->request('GET', $path);
        $this->assertResponseIsSuccessful();
        // Le bouton favori renvoie vers la connexion au lieu de poster.
        $this->assertSelectorExists('a[href*="/login"] .bi-star');

        $this->client->request('GET', $path . '/edit');
        $this->assertResponseRedirects();
        $this->assertStringContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));

        $this->client->request('POST', $path);
        $this->assertResponseRedirects();
        $this->assertStringContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testAnonymousCanSeeAnotherMemberProfileWithoutFriendActions(): void
    {
        $member = $this->createUser();

        $this->client->request('GET', '/profil/' . $member->getId());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('form[action$="/friends/sendRequest/' . $member->getId() . '"]');
        $this->assertSelectorTextNotContains('body', $member->getEmail());
    }

    /** @return Recipe */
    private function createRecipe(): Recipe
    {
        $recipe = (new Recipe())
            ->setAuthor($this->createUser())
            ->setName(substr('acces-' . bin2hex(random_bytes(6)), 0, 30))
            ->setDescription('Recette de test des accès.')
            ->setCreatedAt(new \DateTimeImmutable())
            ->setPortions(4);

        $this->em()->persist($recipe);
        $this->em()->flush();

        return $recipe;
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function publicPathProvider(): iterable
    {
        yield 'CGU' => ['/cgu'];
        yield 'confidentialité' => ['/confidentialite'];
    }

    /**
     * @param string $path
     * @return void
     */
    #[DataProvider('publicPathProvider')]
    public function testLegalPagesArePublic(string $path): void
    {
        $this->client->request('GET', $path);

        $this->assertResponseIsSuccessful();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function adminPathProvider(): iterable
    {
        yield 'utilisateurs admin' => ['admin/user'];
        yield 'relations admin' => ['admin/relationship'];
        yield 'recipes admin' => ['/admin/macuisine/recipe'];
        yield 'ingrédients admin' => ['admin/macuisine/ingredient'];
        yield 'utensils admin' => ['/admin/macuisine/utensil'];
        yield 'categories admin' => ['/admin/ma/cuisine/category'];
        yield 'IMC admin' => ['/admin/monpoids/bmi'];
        yield 'mensurations admin' => ['/admin/monpoids/measurement'];
    }

    /**
     * @param string $path
     * @return void
     */
    #[DataProvider('adminPathProvider')]
    public function testAdminPagesAreForbiddenForRegularUser(string $path): void
    {
        $this->login($this->createUser());

        $this->client->request('GET', $path);

        $this->assertResponseStatusCodeSame(403);
    }

    /**
     * @param string $path
     * @return void
     */
    #[DataProvider('adminPathProvider')]
    public function testAdminPagesAreAccessibleForAdmin(string $path): void
    {
        $this->login($this->createAdmin());

        $this->client->request('GET', $path);

        $this->assertResponseIsSuccessful();
    }

    public function testHomeIsAccessibleForLoggedUser(): void
    {
        $this->login($this->createUser());

        // La racine redirige vers l'accueil MaCuisine.
        $this->client->followRedirects();
        $this->client->request('GET', '/');

        $this->assertResponseIsSuccessful();
    }
}
