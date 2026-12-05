<?php

namespace App\Controller;

use App\Pagination\Pagination;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Pagination d'une liste à partir du paramètre `?page=N`, pour les contrôleurs.
 * Rendu côté gabarit : `{{ include('_pagination.html.twig', { pagination: pagination }) }}`.
 */
trait PaginationTrait
{
    /**
     * Page demandée de la requête ; 404 au-delà de la dernière page. Une valeur absente
     * ou invalide (0, négative, non numérique) ramène à la première page.
     *
     * @param QueryBuilder $queryBuilder Requête triée, sans limite ni décalage
     * @param Request $request
     * @param int $perPage
     * @return Pagination<mixed>
     * @throws NotFoundHttpException
     */
    private function paginate(QueryBuilder $queryBuilder, Request $request, int $perPage): Pagination
    {
        return $this->assertInRange(Pagination::paginate($queryBuilder, $this->requestedPage($request), $perPage));
    }

    /**
     * Comme paginate(), pour une liste déjà en mémoire (ex. fichiers d'un dossier).
     *
     * @param list<mixed> $items Liste complète, déjà triée
     * @param Request $request
     * @param int $perPage
     * @return Pagination<mixed>
     * @throws NotFoundHttpException
     */
    private function paginateArray(array $items, Request $request, int $perPage): Pagination
    {
        return $this->assertInRange(Pagination::fromArray($items, $this->requestedPage($request), $perPage));
    }

    /**
     * @param Request $request
     * @return int
     */
    private function requestedPage(Request $request): int
    {
        $page = filter_var($request->query->get('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $page === false ? 1 : $page;
    }

    /**
     * @param Pagination<mixed> $pagination
     * @return Pagination<mixed>
     * @throws NotFoundHttpException
     */
    private function assertInRange(Pagination $pagination): Pagination
    {
        if ($pagination->isOutOfRange()) {
            throw new NotFoundHttpException('Cette page n\'existe pas.');
        }

        return $pagination;
    }
}
