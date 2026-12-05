<?php

namespace App\Tests\Functional\MaCuisine;

use App\Controller\MaCuisine\MaCuisineController;
use App\Entity\MaCuisine\Ingredient;
use App\Entity\MaCuisine\Recipe;
use App\Entity\MaCuisine\RefRecipeIngredient;
use App\Entity\User;
use App\Tests\Functional\AppWebTestCase;

/**
 * Pagination du fil et de « Mes recettes » : taille des pages, conservation des filtres
 * dans les liens, pages hors limites, et absence de doublons avec les filtres à jointure.
 */
class RecipePaginationTest extends AppWebTestCase
{
    private const PER_PAGE = MaCuisineController::RECIPES_PER_PAGE;

    /**
     * Crée $count recettes dont le nom contient $marker (pour les isoler par recherche),
     * de la plus ancienne à la plus récente.
     *
     * @param int $count
     * @param string $marker
     * @param User|null $author
     * @param Ingredient[] $ingredients
     * @return Recipe[]
     */
    private function createRecipes(int $count, string $marker, ?User $author = null, array $ingredients = []): array
    {
        $author ??= $this->createUser();
        $recipes = [];

        for ($i = 1; $i <= $count; $i++) {
            $recipe = (new Recipe())
                ->setAuthor($author)
                ->setName(sprintf('%s-%02d', $marker, $i))
                ->setDescription('Recette de test de la pagination.')
                ->setCreatedAt(new \DateTimeImmutable(sprintf('-%d minutes', $count - $i)));
            $this->em()->persist($recipe);

            foreach ($ingredients as $ingredient) {
                $ref = (new RefRecipeIngredient())
                    ->setRecipe($recipe)
                    ->setIngredient($ingredient)
                    ->setQuantity(1.0)
                    ->setUnite('u');
                $this->em()->persist($ref);
            }

            $recipes[] = $recipe;
        }
        $this->em()->flush();

        return $recipes;
    }

    /** @return string Marqueur court et unique (Recipe.name est limité à 30 caractères) */
    private function marker(): string
    {
        return 'pg' . bin2hex(random_bytes(5));
    }

    /** @return string[] Noms des recettes affichées sur la page courante */
    private function displayedNames(): array
    {
        return $this->client->getCrawler()->filter('article.feed-post .post-title')->each(
            static fn ($node) => trim($node->text())
        );
    }

    public function testFeedIsSplitIntoPagesNewestFirst(): void
    {
        $marker = $this->marker();
        $this->createRecipes(self::PER_PAGE + 2, $marker);

        $this->client->request('GET', '/macuisine/feed?q=' . $marker);
        $this->assertResponseIsSuccessful();
        $firstPage = $this->displayedNames();
        $this->assertCount(self::PER_PAGE, $firstPage);
        $this->assertSame(sprintf('%s-%02d', $marker, self::PER_PAGE + 2), $firstPage[0]);
        $this->assertSelectorTextContains('nav[aria-label="Pagination"]', 'Page 1 sur 2');

        $this->client->request('GET', '/macuisine/feed?q=' . $marker . '&page=2');
        $this->assertResponseIsSuccessful();
        $this->assertSame([$marker . '-02', $marker . '-01'], $this->displayedNames());
    }

    public function testPaginationLinksKeepTheSearchAndFilters(): void
    {
        $marker = $this->marker();
        $this->createRecipes(self::PER_PAGE + 1, $marker);

        $crawler = $this->client->request('GET', '/macuisine/feed?q=' . $marker);
        $next = $crawler->filter('nav[aria-label="Pagination"] a[rel="next"]')->attr('href');

        $this->assertNotNull($next);
        parse_str((string) parse_url($next, PHP_URL_QUERY), $query);
        $this->assertSame(['q' => $marker, 'page' => '2'], $query);
    }

    public function testNoPaginationForASinglePage(): void
    {
        $marker = $this->marker();
        $this->createRecipes(3, $marker);

        $this->client->request('GET', '/macuisine/feed?q=' . $marker);

        $this->assertCount(3, $this->displayedNames());
        $this->assertSelectorNotExists('nav[aria-label="Pagination"]');
    }

    public function testPageBeyondTheLastOneIsNotFound(): void
    {
        $marker = $this->marker();
        $this->createRecipes(2, $marker);

        $this->client->request('GET', '/macuisine/feed?q=' . $marker . '&page=2');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testInvalidPageFallsBackToTheFirstPage(): void
    {
        $marker = $this->marker();
        $this->createRecipes(2, $marker);

        $this->client->request('GET', '/macuisine/feed?q=' . $marker . '&page=abc');

        $this->assertResponseIsSuccessful();
        $this->assertCount(2, $this->displayedNames());
    }

    public function testJoinedFiltersDoNotDuplicateRecipesNorShrinkPages(): void
    {
        $marker = $this->marker();
        $ingredients = [];
        foreach (['a', 'b'] as $letter) {
            $ingredient = (new Ingredient())->setName($marker . '-ing-' . $letter);
            $this->em()->persist($ingredient);
            $ingredients[] = $ingredient;
        }
        $this->em()->flush();
        // Chaque recette contient les deux ingrédients filtrés : la jointure double les lignes SQL.
        $this->createRecipes(self::PER_PAGE + 1, $marker, ingredients: $ingredients);

        $ids = array_map(static fn (Ingredient $i) => 'ingredients[]=' . $i->getId(), $ingredients);
        $this->client->request('GET', '/macuisine/feed?' . implode('&', $ids));

        $firstPage = $this->displayedNames();
        $this->assertCount(self::PER_PAGE, $firstPage);
        $this->assertSame($firstPage, array_unique($firstPage));
        $this->assertSelectorTextContains('nav[aria-label="Pagination"]', (self::PER_PAGE + 1) . ' recettes');
    }

    public function testMyRecipesArePaginated(): void
    {
        $author = $this->createUser();
        $marker = $this->marker();
        $this->createRecipes(self::PER_PAGE + 1, $marker, $author);
        $this->login($author);

        $this->client->request('GET', '/macuisine/mine');
        $this->assertCount(self::PER_PAGE, $this->displayedNames());

        $this->client->request('GET', '/macuisine/mine?page=2');
        $this->assertSame([$marker . '-01'], $this->displayedNames());
    }
}
