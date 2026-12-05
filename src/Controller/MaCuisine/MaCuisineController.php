<?php

namespace App\Controller\MaCuisine;

use App\Entity\MaCuisine\Recipe;
use App\Entity\User;
use App\Form\MaCuisine\RecipeType;
use App\Handler\ImageHandler;
use App\Controller\PaginationTrait;
use App\Handler\RecipeFormHandler;
use App\Pagination\Pagination;
use App\Provider\RecipeFeedOptionProvider;
use App\Repository\MaCuisine\CategoryRepository;
use App\Repository\MaCuisine\FavoriteRepository;
use App\Repository\MaCuisine\IngredientRepository;
use App\Repository\MaCuisine\RecipeRepository;
use App\Repository\MaCuisine\UtensilRepository;
use App\Security\Voter\RecipeVoter;
use Doctrine\ORM\EntityManagerInterface;
use Imagine\Exception\RuntimeException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Filesystem\Exception\FileNotFoundException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * CRUD des recettes MaCuisine côté utilisateur.
 * L'endpoint AJAX /ajax/ingredients alimente l'autocomplete d'ingrédients dans le formulaire.
 *
 * Les pages en lecture seule (accueil, fil, recette, autocomplete) sont publiques ;
 * tout ce qui écrit en base, ou dépend de l'utilisateur connecté, exige ROLE_USER ;
 * modifier ou supprimer une recette exige en plus d'en être l'auteur ou admin (RecipeVoter).
 */
#[Route('/macuisine', name:'app_macuisine_')]
final class MaCuisineController extends AbstractController
{
    use PaginationTrait;

    /** Recettes par page dans le fil et « Mes recettes ». */
    public const RECIPES_PER_PAGE = 10;

    /**
     * Tableau de bord MaCuisine : recettes récentes et compteurs globaux.
     *
     * @param RecipeRepository $recipeRepository
     * @param IngredientRepository $ingredientRepository
     * @return Response
     */
    #[Route(name: 'index')]
    public function dashboard(RecipeRepository $recipeRepository, IngredientRepository $ingredientRepository): Response
    {
        $recentRecipes = $recipeRepository->createQueryBuilder('r')
            ->orderBy('r.createdAt', 'DESC')
            ->setMaxResults(6)
            ->getQuery()
            ->getResult();

        $user = $this->getUser();

        return $this->render('MaCuisine/index.html.twig', [
            'recentRecipes' => $recentRecipes,
            'totalRecipes' => $recipeRepository->count([]),
            'totalIngredients' => $ingredientRepository->count([]),
            // null pour un visiteur anonyme : le gabarit masque alors la carte « vos recettes ».
            'myRecipesCount' => $user ? $recipeRepository->count(['author' => $user]) : null,
        ]);
    }

    /**
     * @param Request $request
     * @param RecipeRepository $recipeRepository
     * @param CategoryRepository $categoryRepository
     * @param UtensilRepository $utensilRepository
     * @param FavoriteRepository $favoriteRepository
     * @param RecipeFeedOptionProvider $recipeFeedOptionProvider
     * @return Response
     */
    #[Route('/feed', name: 'feed', methods: ['GET'])]
    public function index(
        Request $request,
        RecipeRepository $recipeRepository,
        CategoryRepository $categoryRepository,
        UtensilRepository $utensilRepository,
        FavoriteRepository $favoriteRepository,
        RecipeFeedOptionProvider $recipeFeedOptionProvider,
    ): Response {
        $query = $request->query->get('q');
        $ingredients = $request->query->all('ingredients');
        $utensils = $request->query->all('utensils');
        $categories = $request->query->all('categories');
        $difficulty = $request->query->get('difficulty');
        $cost = $request->query->get('cost');
        $time = $request->query->get('time');

        $difficulty = ($difficulty !== null && $difficulty !== '') ? (int) $difficulty : null;
        $cost = ($cost !== null && $cost !== '') ? (int) $cost : null;
        $time = ($time !== null && $time !== '') ? (int) $time : null;

        // Sans filtre, la requête renvoie toutes les recettes : seule la page demandée est chargée.
        /** @var Pagination<Recipe> $pagination */
        $pagination = $this->paginate(
            $recipeRepository->createFilteredQueryBuilder(
                $query,
                $ingredients,
                $utensils,
                $categories,
                $difficulty,
                $cost,
                $time
            ),
            $request,
            self::RECIPES_PER_PAGE
        );

        return $this->render('MaCuisine/recipe/feed.html.twig', [
            'recipes' => $pagination->items,
            'pagination' => $pagination,
            'mine' => false,
        ] + $recipeFeedOptionProvider->feedFilterOptions(
            $categoryRepository,
            $utensilRepository,
            $favoriteRepository,
            $pagination->items
        ));
    }

    /**
     * @param Request $request
     * @param RecipeRepository $recipeRepository
     * @param CategoryRepository $categoryRepository
     * @param UtensilRepository $utensilRepository
     * @param FavoriteRepository $favoriteRepository
     * @param RecipeFeedOptionProvider $recipeFeedOptionProvider
     * @return Response
     */
    #[Route('/mine', name:'mine'), IsGranted('ROLE_USER')]
    public function mine(
        Request $request,
        RecipeRepository $recipeRepository,
        CategoryRepository $categoryRepository,
        UtensilRepository $utensilRepository,
        FavoriteRepository $favoriteRepository,
        RecipeFeedOptionProvider $recipeFeedOptionProvider,
    ): Response {
        /** @var User $user ROLE_USER garanti par IsGranted */
        $user = $this->getUser();
        /** @var Pagination<Recipe> $pagination */
        $pagination = $this->paginate(
            $recipeRepository->createByAuthorQueryBuilder($user),
            $request,
            self::RECIPES_PER_PAGE
        );

        return $this->render('MaCuisine/recipe/feed.html.twig', [
            'recipes' => $pagination->items,
            'pagination' => $pagination,
            'mine' => true,
        ] + $recipeFeedOptionProvider->feedFilterOptions(
            $categoryRepository,
            $utensilRepository,
            $favoriteRepository,
            $pagination->items
        ));
    }

    /**
     * @param Request $request
     * @param RecipeFormHandler $recipeFormHandler
     * @param UtensilRepository $utensilRepository
     * @return Response
     */
    #[Route('/new', name: 'recipe_new', methods: ['GET', 'POST']), IsGranted('ROLE_USER')]
    public function new(
        Request $request,
        RecipeFormHandler $recipeFormHandler,
        UtensilRepository $utensilRepository
    ): Response {
        $recipe = new Recipe();
        $form = $this->createForm(RecipeType::class, $recipe);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $imageFile = $form->get('image')->getData();
            if ($imageFile) {
                try {
                    $recipeFormHandler->addImage($imageFile, $recipe);
                } catch (RuntimeException) {
                    $this->addFlash('danger', 'Le fichier image fourni n\'est pas une image valide.');
                }
            }

            $submittedData = $request->request->all();
            $recipeFormHandler->persistAndFlush($recipe, $submittedData);

            return $this->redirectToRoute('app_macuisine_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('MaCuisine/recipe/new.html.twig', [
            'recipe' => $recipe,
            'form' => $form,
            'utensils' => array_map(
                fn ($u) => ['id' => $u->getId(), 'name' => $u->getName()],
                $utensilRepository->findAll()
            ),
            'selectedUtensils' => [],
        ]);
    }

    /**
     * @param Recipe $recipe
     * @param FavoriteRepository $favoriteRepository
     * @return Response
     */
    #[Route('/{id}', name: 'recipe_show', methods: ['GET'])]
    public function show(Recipe $recipe, FavoriteRepository $favoriteRepository): Response
    {
        $user = $this->getUser();
        $isFavorite = $user instanceof User && $favoriteRepository->isFavorite($recipe, $user);

        return $this->render('MaCuisine/recipe/show.html.twig', [
            'recipe' => $recipe,
            'isFavorite' => $isFavorite,
            'favoriteCount' => $favoriteRepository->count(['recipe' => $recipe]),
        ]);
    }

    /**
     * @param Request $request
     * @param Recipe $recipe
     * @param RecipeFormHandler $recipeFormHandler
     * @param UtensilRepository $utensilRepository
     * @return Response
     */
    #[Route('/{id}/edit', name: 'recipe_edit', methods: ['GET', 'POST'])]
    #[IsGranted(RecipeVoter::EDIT, subject: 'recipe')]
    public function edit(
        Request $request,
        Recipe $recipe,
        RecipeFormHandler $recipeFormHandler,
        UtensilRepository $utensilRepository
    ): Response {
        $currentImage = $recipe->getImage();
        $form = $this->createForm(RecipeType::class, $recipe);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $imageFile = $form->get('image')->getData();
            if ($imageFile) {
                try {
                    $recipeFormHandler->addImage($imageFile, $recipe, $currentImage);
                } catch (RuntimeException) {
                    $this->addFlash('danger', 'Le fichier image fourni n\'est pas une image valide.');
                }
            }

            $submittedData = $request->request->all();
            $recipeFormHandler->persistAndFlush($recipe, $submittedData);

            return $this->redirectToRoute(
                'app_macuisine_recipe_show',
                ['id' => $recipe->getId()],
                Response::HTTP_SEE_OTHER
            );
        }

        $refs = $recipe->getRefRecipeIngredients();
        $ingredientsList = [];
        foreach ($refs as $ref) {
            $ingredient = $ref->getIngredient();
            $ingredientsList[$ingredient->getId()] = [
                'name' => $ingredient->getName(),
                'quantity' => $ref->getQuantity(),
                'unit' => $ref->getUnite()
            ];
        }

        $selectedUtensils = [];
        foreach ($recipe->getUtensil() as $u) {
            $selectedUtensils[] = $u->getId();
        }

        return $this->render('MaCuisine/recipe/edit.html.twig', [
            'recipe' => $recipe,
            'form' => $form,
            'ingredients' => $ingredientsList,
            'utensils' => array_map(
                fn ($u) => ['id' => $u->getId(), 'name' => $u->getName()],
                $utensilRepository->findAll()
            ),
            'selectedUtensils' => $selectedUtensils,
        ]);
    }

    /**
     * @param Request $request
     * @param Recipe $recipe
     * @param EntityManagerInterface $entityManager
     * @param ImageHandler $imgHandler
     * @return Response
     */
    #[Route('/{id}', name: 'recipe_delete', methods: ['POST'])]
    #[IsGranted(RecipeVoter::DELETE, subject: 'recipe')]
    public function delete(
        Request $request,
        Recipe $recipe,
        EntityManagerInterface $entityManager,
        ImageHandler $imgHandler
    ): Response {
        if ($this->isCsrfTokenValid('delete' . $recipe->getId(), $request->getPayload()->getString('_token'))) {
            $filename = $recipe->getImage();
            if ($filename) {
                try {
                    $imgHandler->removeRecipeImage($filename);
                } catch (FileNotFoundException  $th) {
                    $filename = null;
                }
            }

            $entityManager->remove($recipe);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_macuisine_index', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * @param Request $request
     * @param IngredientRepository $ingredientRepository
     * @return JsonResponse
     */
    #[Route('/ajax/ingredients', name: 'recipe_ingredients_ajax', methods: ['GET'])]
    public function ingredientsAjax(
        Request $request,
        IngredientRepository $ingredientRepository
    ): JsonResponse {
        $term = $request->query->get('term');

        if ($term === null) {
            $rawIngredients = $ingredientRepository->findAll();
        } else {
            $rawIngredients = $ingredientRepository->findNameLike($term);
        }
        $handledIngredients = [];
        foreach ($rawIngredients as $ingredient) {
            $handledIngredients[] = [
                'id' => $ingredient->getId(),
                'name' => $ingredient->getName(),
            ];
        }

        return $this->json($handledIngredients);
    }
}
