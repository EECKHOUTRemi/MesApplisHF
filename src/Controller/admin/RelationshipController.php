<?php

namespace App\Controller\admin;

use App\Controller\PaginationTrait;
use App\Entity\Friends\Relationship;
use App\Form\RelationshipType;
use App\Pagination\Pagination;
use App\Repository\Friends\RelationshipRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('admin/relationship', name: 'app_admin_relationship_')]
/** CRUD admin des relations entre utilisateurs. */
final class RelationshipController extends AbstractController
{
    use PaginationTrait;

    /**
     * @param Request $request
     * @param RelationshipRepository $relationshipRepository
     * @return Response
     */
    #[Route(name: 'index', methods: ['GET'])]
    public function index(Request $request, RelationshipRepository $relationshipRepository): Response
    {
        $pagination = $this->paginate(
            $relationshipRepository->createAllWithUsersQueryBuilder(),
            $request,
            Pagination::ADMIN_PER_PAGE
        );

        return $this->render('admin/relationship/index.html.twig', [
            'relationships' => $pagination->items,
            'pagination' => $pagination,
        ]);
    }

    /**
     * @param Request $request
     * @param EntityManagerInterface $entityManager
     * @return Response
     */
    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $relationship = new Relationship();
        $form = $this->createForm(RelationshipType::class, $relationship);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Horodatage posé ici, comme côté utilisateur : jamais saisi à la main.
            $relationship->setCreatedAt(new \DateTimeImmutable());

            $entityManager->persist($relationship);
            $entityManager->flush();

            $this->addFlash('success', 'Relation créée.');

            return $this->redirectToRoute('app_admin_relationship_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/relationship/new.html.twig', [
            'relationship' => $relationship,
            'form' => $form,
        ]);
    }

    /**
     * @param Relationship $relationship
     * @return Response
     */
    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(Relationship $relationship): Response
    {
        return $this->render('admin/relationship/show.html.twig', [
            'relationship' => $relationship,
        ]);
    }

    /**
     * @param Request $request
     * @param Relationship $relationship
     * @param EntityManagerInterface $entityManager
     * @return Response
     */
    #[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Relationship $relationship, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(RelationshipType::class, $relationship);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $relationship->setUpdatedAt(new \DateTimeImmutable());
            $entityManager->flush();

            $this->addFlash('success', 'Relation mise à jour.');

            return $this->redirectToRoute('app_admin_relationship_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/relationship/edit.html.twig', [
            'relationship' => $relationship,
            'form' => $form,
        ]);
    }

    /**
     * @param Request $request
     * @param Relationship $relationship
     * @param EntityManagerInterface $entityManager
     * @return Response
     */
    #[Route('/{id}', name: 'delete', methods: ['POST'])]
    public function delete(
        Request $request,
        Relationship $relationship,
        EntityManagerInterface $entityManager
    ): Response {
        if ($this->isCsrfTokenValid('delete' . $relationship->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($relationship);
            $entityManager->flush();

            $this->addFlash('success', 'Relation supprimée.');
        }

        return $this->redirectToRoute('app_admin_relationship_index', [], Response::HTTP_SEE_OTHER);
    }
}
