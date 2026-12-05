<?php

namespace App\Controller\admin;

use App\Controller\PaginationTrait;
use App\Entity\User;
use App\Form\UserType;
use App\Generator\RandomStringGenerator;
use App\Notifier\EmailNotifier;
use App\Pagination\Pagination;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Random\RandomException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('admin/user', name: 'app_admin_user_')]
/** CRUD admin des comptes utilisateurs (gestion des rôles incluse). */
final class UserController extends AbstractController
{
    use PaginationTrait;

    /**
     * @param Request $request
     * @param UserRepository $userRepository
     * @return Response
     */
    #[Route(name: 'index', methods: ['GET'])]
    public function index(Request $request, UserRepository $userRepository): Response
    {
        /** @var Pagination<User> $pagination */
        $pagination = $this->paginate(
            $userRepository->createQueryBuilder('u')->orderBy('u.id', 'ASC'),
            $request,
            Pagination::ADMIN_PER_PAGE
        );

        return $this->render('admin/user/index.html.twig', [
            'users' => $pagination->items,
            'pagination' => $pagination,
        ]);
    }

    /**
     * @throws RandomException
     * @throws TransportExceptionInterface
     */
    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        RandomStringGenerator $randomStringGenerator,
        EmailNotifier $emailNotifier,
        UserPasswordHasherInterface $passwordHasher,
    ): Response {
        $user = new User();
        $form = $this->createForm(UserType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $password = $randomStringGenerator->generateRandomString();
            $passwordHashed = $passwordHasher->hashPassword($user, $password);

            $user->setPassword($passwordHashed);
            $entityManager->persist($user);
            $entityManager->flush();

            $emailNotifier->sendPasswordChangeRequestEmail($user->getEmail(), $password);

            return $this->redirectToRoute('app_admin_user_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/user/new.html.twig', [
            'user' => $user,
            'form' => $form,
        ]);
    }

    /**
     * @param User $user
     * @return Response
     */
    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(User $user): Response
    {
        return $this->render('admin/user/show.html.twig', [
            'user' => $user,
        ]);
    }

    /**
     * @param Request $request
     * @param User $user
     * @param EntityManagerInterface $entityManager
     * @return Response
     */
    #[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, User $user, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(UserType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_admin_user_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/user/edit.html.twig', [
            'user' => $user,
            'form' => $form,
        ]);
    }

    /**
     * @param Request $request
     * @param User $user
     * @param EntityManagerInterface $entityManager
     * @return Response
     */
    #[Route('/{id}', name: 'delete', methods: ['POST'])]
    public function delete(Request $request, User $user, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete' . $user->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($user);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_admin_user_index', [], Response::HTTP_SEE_OTHER);
    }
}
