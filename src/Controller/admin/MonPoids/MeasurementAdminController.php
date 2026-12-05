<?php

namespace App\Controller\admin\MonPoids;

use App\Controller\PaginationTrait;
use App\Pagination\Pagination;
use App\Repository\MonPoids\MeasurementRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/monpoids/measurement', name: 'app_admin_monpoids_measurement_')]
/** Vue admin en lecture seule des mensurations de tous les utilisateurs. */
final class MeasurementAdminController extends AbstractController
{
    use PaginationTrait;

    /**
     * @param Request $request
     * @param MeasurementRepository $measurementRepository
     * @return Response
     */
    #[Route(name: 'index', methods: ['GET'])]
    public function index(Request $request, MeasurementRepository $measurementRepository): Response
    {
        $pagination = $this->paginate(
            $measurementRepository->createQueryBuilder('m')->orderBy('m.createdAt', 'DESC')->addOrderBy('m.id', 'DESC'),
            $request,
            Pagination::ADMIN_PER_PAGE
        );

        return $this->render('admin/MonPoids/measurement/index.html.twig', [
            'measurements' => $pagination->items,
            'pagination' => $pagination,
        ]);
    }
}
