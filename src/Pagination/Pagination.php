<?php

namespace App\Pagination;

use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * Une page de résultats Doctrine : les éléments de la page courante et de quoi afficher la navigation.
 *
 * Repose sur le Paginator de Doctrine, qui compte et découpe côté SQL : seule la page
 * demandée est chargée en mémoire, et les jointures (filtres ingrédients, ustensiles…)
 * ne faussent ni le nombre de résultats ni la taille des pages.
 *
 * @template T
 */
final readonly class Pagination
{
    /** Éléments par page dans les listes de l'administration. */
    public const ADMIN_PER_PAGE = 20;

    /**
     * @param list<T> $items
     * @param int $page
     * @param int $perPage
     * @param int $total
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
    ) {
    }

    /**
     * Le type des éléments dépend de la requête : l'appelant le précise via `@var Pagination<Entité>`.
     *
     * @param QueryBuilder $queryBuilder Requête triée, sans limite ni décalage
     * @param int $page Numéro de page, à partir de 1
     * @param int $perPage
     * @return self<mixed>
     */
    public static function paginate(QueryBuilder $queryBuilder, int $page, int $perPage): self
    {
        $page = max(1, $page);
        $queryBuilder
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);

        // fetchJoinCollection : dédoublonne les recettes multipliées par les jointures des filtres.
        $paginator = new Paginator($queryBuilder, fetchJoinCollection: true);

        /** @var list<mixed> $items */
        $items = iterator_to_array($paginator, false);

        return new self($items, $page, $perPage, count($paginator));
    }

    /**
     * Pagination d'une liste déjà en mémoire (ex. fichiers d'un dossier).
     *
     * @param list<mixed> $items Liste complète, déjà triée
     * @param int $page Numéro de page, à partir de 1
     * @param int $perPage
     * @return self<mixed>
     */
    public static function fromArray(array $items, int $page, int $perPage): self
    {
        $page = max(1, $page);

        return new self(
            array_slice($items, ($page - 1) * $perPage, $perPage),
            $page,
            $perPage,
            count($items)
        );
    }

    /** @return int */
    public function pageCount(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }

    /**
     * Page demandée au-delà de la dernière (lien périmé, URL modifiée à la main).
     *
     * @return bool
     */
    public function isOutOfRange(): bool
    {
        return $this->page > $this->pageCount();
    }

    /** @return bool */
    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    /** @return bool */
    public function hasNext(): bool
    {
        return $this->page < $this->pageCount();
    }

    /**
     * Numéros à afficher : la première et la dernière page, et une fenêtre autour de la page
     * courante ; null marque un saut (« … »).
     *
     * @param int $around Nombre de pages affichées de chaque côté de la page courante
     * @return list<int|null>
     */
    public function pageNumbers(int $around = 2): array
    {
        $last = $this->pageCount();
        $numbers = [];
        $previous = 0;

        for ($n = 1; $n <= $last; $n++) {
            if ($n !== 1 && $n !== $last && abs($n - $this->page) > $around) {
                continue;
            }
            if ($n - $previous > 1) {
                $numbers[] = null;
            }
            $numbers[] = $n;
            $previous = $n;
        }

        return $numbers;
    }
}
