<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Friends\Relationship;
use App\Pagination\Pagination;
use App\Tests\Functional\AppWebTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Pagination des listes de l'administration (la base de test est vide au début de chaque test).
 */
class AdminPaginationTest extends AppWebTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function adminListProvider(): iterable
    {
        yield 'utilisateurs' => ['/admin/user'];
        yield 'photos de profil' => ['/admin/pfp'];
        yield 'relations' => ['/admin/relationship'];
        yield 'recettes' => ['/admin/macuisine/recipe'];
        yield 'favoris' => ['/admin/macuisine/favorite'];
        yield 'ingrédients' => ['/admin/macuisine/ingredient'];
        yield 'ustensiles' => ['/admin/macuisine/utensil'];
        yield 'catégories' => ['/admin/ma/cuisine/category'];
        yield 'images de recettes' => ['/admin/macuisine/images'];
        yield 'IMC' => ['/admin/monpoids/bmi'];
        yield 'mesures' => ['/admin/monpoids/measurement'];
    }

    /**
     * Les listes paginées répondent sur ?page=1 et renvoient 404 sur une page inexistante.
     *
     * @param string $path
     * @return void
     */
    #[DataProvider('adminListProvider')]
    public function testListIsPaginated(string $path): void
    {
        $this->login($this->createAdmin());

        $this->client->request('GET', $path . '?page=1');
        $this->assertResponseIsSuccessful();

        $this->client->request('GET', $path . '?page=999');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testRelationshipsAreSplitAcrossPages(): void
    {
        $admin = $this->createAdmin();
        $total = Pagination::ADMIN_PER_PAGE + 1;
        for ($i = 0; $i < $total; $i++) {
            $relationship = (new Relationship())
                ->setuser1($admin)
                ->setuser2($this->createUser())
                ->setStatus(Relationship::STATUS_ACCEPTED)
                ->setCreatedAt(new \DateTimeImmutable());
            $this->em()->persist($relationship);
        }
        $this->em()->flush();
        $this->login($admin);

        // La requête joint les deux utilisateurs : chaque page doit tout de même compter
        // ADMIN_PER_PAGE relations, et le total ne pas être multiplié par la jointure.
        $crawler = $this->client->request('GET', '/admin/relationship');
        $this->assertCount(Pagination::ADMIN_PER_PAGE, $crawler->filter('tbody tr'));
        $this->assertSelectorTextContains('nav[aria-label="Pagination"]', $total . ' relations');

        $crawler = $this->client->request('GET', '/admin/relationship?page=2');
        $this->assertCount(1, $crawler->filter('tbody tr'));
    }
}
