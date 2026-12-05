<?php

namespace App\Controller\admin;

use App\Controller\PaginationTrait;
use App\Handler\ImageHandler;
use App\Pagination\Pagination;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Exception\FileNotFoundException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('admin/pfp', name: 'app_admin_pfp_')]
class PfpController extends AbstractController
{
    use PaginationTrait;

    /**
     * @param Request $request
     * @param string $profilesImagesDirectory
     * @return Response
     */
    #[Route(name: 'index', methods: ['GET'])]
    public function index(
        Request $request,
        #[Autowire(param: 'profile_images_directory')] string $profilesImagesDirectory,
    ): Response {
        $images = [];

        if (is_dir($profilesImagesDirectory)) {
            foreach (scandir($profilesImagesDirectory) ?: [] as $file) {
                if (preg_match('/\.(jpe?g|png|gif|webp|avif)$/i', $file)) {
                    $images[] = $file;
                }
            }
        }

        $pagination = $this->paginateArray($images, $request, Pagination::ADMIN_PER_PAGE);

        return $this->render('admin/user/pfp.html.twig', [
            'images' => $pagination->items,
            'pagination' => $pagination,
        ]);
    }

    /**
     * @param Request $request La requête HTTP courante
     * @param string $imageToDelete Nom du fichier image à supprimer
     * @param ImageHandler $imgHandler
     * @return Response
     */
    #[Route('/delete/{imageToDelete}', name: 'delete', methods: ['POST'])]
    public function delete(Request $request, string $imageToDelete, ImageHandler $imgHandler): Response
    {
        if (!$this->isCsrfTokenValid('delete-image', $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');
            return $this->redirectToRoute('app_admin_pfp_index');
        }

        $filename = basename($imageToDelete);

        try {
            $imgHandler->removePfpImage($filename);
            $this->addFlash('success', sprintf('Image « %s » supprimée.', $filename));
        } catch (FileNotFoundException $e) {
            $this->addFlash('danger', sprintf('Image « %s » introuvable.', $filename));
        }

        return $this->redirectToRoute('app_admin_pfp_index');
    }
}
