<?php

namespace App\Tests\Functional\MaCuisine;

use App\Entity\MaCuisine\Recipe;
use App\Entity\User;
use App\Tests\Functional\AppWebTestCase;

/**
 * Vérifie RecipeVoter de bout en bout : seuls l'auteur d'une recette et les admins
 * peuvent la modifier ou la supprimer, et les boutons ne s'affichent que pour eux.
 */
class RecipeAccessTest extends AppWebTestCase
{
    /**
     * @param User $author
     * @return Recipe
     */
    private function createRecipe(User $author): Recipe
    {
        $recipe = (new Recipe())
            ->setAuthor($author)
            ->setName(substr('voter-' . bin2hex(random_bytes(6)), 0, 30))
            ->setDescription('Recette de test des droits.')
            ->setCreatedAt(new \DateTimeImmutable());

        $this->em()->persist($recipe);
        $this->em()->flush();

        return $recipe;
    }

    public function testAuthorCanEditAndSeesTheButtons(): void
    {
        $author = $this->createUser();
        $recipe = $this->createRecipe($author);
        $this->login($author);

        $this->client->request('GET', '/macuisine/' . $recipe->getId());
        $this->assertSelectorExists('a[href$="/macuisine/' . $recipe->getId() . '/edit"]');

        $this->client->request('GET', '/macuisine/' . $recipe->getId() . '/edit');
        $this->assertResponseIsSuccessful();
    }

    public function testAuthorCanDeleteTheirRecipe(): void
    {
        $author = $this->createUser();
        $recipe = $this->createRecipe($author);
        $recipeId = $recipe->getId();
        $this->login($author);

        $crawler = $this->client->request('GET', '/macuisine/' . $recipeId);
        $this->client->submit($crawler->selectButton('Supprimer')->form());

        $this->assertResponseRedirects();
        $this->em()->clear();
        $this->assertNull($this->em()->getRepository(Recipe::class)->find($recipeId));
    }

    public function testOtherUserCannotEditOrDelete(): void
    {
        $recipe = $this->createRecipe($this->createUser());
        $recipeId = $recipe->getId();
        $this->login($this->createUser());

        $this->client->request('GET', '/macuisine/' . $recipeId);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('a[href$="/macuisine/' . $recipeId . '/edit"]');

        $this->client->request('GET', '/macuisine/' . $recipeId . '/edit');
        $this->assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/macuisine/' . $recipeId);
        $this->assertResponseStatusCodeSame(403);

        $this->em()->clear();
        $this->assertNotNull($this->em()->getRepository(Recipe::class)->find($recipeId));
    }

    public function testAdminCanEditAnyRecipe(): void
    {
        $recipe = $this->createRecipe($this->createUser());
        $this->login($this->createAdmin());

        $this->client->request('GET', '/macuisine/' . $recipe->getId() . '/edit');

        $this->assertResponseIsSuccessful();
    }
}
