<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\Friends\RelationshipRepository;
use App\Repository\MaCuisine\RecipeRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/profil', name: 'app_profil_')]
/**
 * Affiche la page de profil public de l'utilisateur connecté et des autres membres.
 * Le profil d'un autre membre est consultable sans être connecté ; son propre profil exige ROLE_USER.
 */
final class ProfilController extends AbstractController
{
    /** @return Response */
    #[Route(name: 'index'), IsGranted('ROLE_USER')]
    public function index(): Response
    {
        return $this->render('profil/index.html.twig', [
            'profil' => $this->getUser(),
        ]);
    }

    /**
     * @param int $id
     * @param UserRepository $userRepository
     * @param RelationshipRepository $relationshipRepository
     * @param RecipeRepository $recipeRepository
     * @return Response
     */
    #[Route('/{id}', name: 'seeOtherUser', requirements: ['id' => '[0-9]+'], methods: ['GET'])]
    public function seeOtherUser(
        int $id,
        UserRepository $userRepository,
        RelationshipRepository $relationshipRepository,
        RecipeRepository $recipeRepository,
    ): Response {
        $other = $userRepository->find($id);

        if ($other === null) {
            throw $this->createNotFoundException('Utilisateur introuvable.');
        }

        // null pour un visiteur anonyme : pas de relation d'amitié à afficher.
        $currentUser = $this->getUser();

        // Le template bascule sur l'UI « mon profil » (dont la modale photo) dès que le profil
        // consulté est celui de l'utilisateur connecté, or seul index() fournit `pictureForm`.
        // On redirige donc vers l'URL canonique plutôt que de rendre une page incomplète.
        if ($currentUser instanceof User && $other->getId() === $currentUser->getId()) {
            return $this->redirectToRoute('app_profil_index');
        }

        $relationship = $currentUser instanceof User
            ? $relationshipRepository->findRelationShipByUsers($currentUser, $other)
            : null;

        return $this->render('profil/index.html.twig', [
            'profil'         => $other,
            'relationStatus' => $relationship?->getStatus(),
            'relationUpdatedAt' => $relationship?->getUpdatedAt()?->format('d/m/Y'),
            // Déjà visibles de tous dans le fil MaCuisine : rien de nouveau n'est exposé.
            'recipes'        => $recipeRepository->findBy(['author' => $other], ['createdAt' => 'DESC']),
        ]);
    }
}
