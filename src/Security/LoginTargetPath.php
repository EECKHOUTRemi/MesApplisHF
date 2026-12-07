<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/**
 * Page de retour après connexion / inscription.
 *
 * Quand l'accès à une page protégée est refusé, Symfony mémorise déjà l'URL demandée en session.
 * Ce service couvre l'autre cas : un clic volontaire sur « Se connecter » / « S'inscrire ».
 * Les liens portent alors `?_target_path=<page courante>`, que /login et /register mémorisent
 * en session à leur tour ; le pare-feu y renvoie après une connexion réussie.
 */
final class LoginTargetPath
{
    use TargetPathTrait;

    public const QUERY_PARAMETER = '_target_path';

    private const FIREWALL = 'main';

    /** Pages d'authentification : y revenir après connexion n'aurait pas de sens (ou bouclerait). */
    private const AUTH_PATH_PREFIXES = ['/login', '/logout', '/register', '/verify', '/reset-password'];

    /**
     * @param RequestStack $requestStack
     */
    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    /**
     * URL de la page courante, à passer aux liens de connexion ; null si elle ne doit pas servir de retour.
     *
     * @return string|null
     */
    public function current(): ?string
    {
        $request = $this->requestStack->getMainRequest();

        if ($request === null || !$request->isMethod('GET')) {
            return null;
        }

        $path = $request->getRequestUri();

        return $this->isSafe($path) ? $path : null;
    }

    /**
     * Mémorise en session la page de retour reçue en paramètre, si elle est sûre.
     *
     * @param Request $request
     * @return void
     */
    public function rememberFrom(Request $request): void
    {
        $path = $request->query->get(self::QUERY_PARAMETER);

        if (is_string($path) && $this->isSafe($path) && $request->hasSession()) {
            $this->saveTargetPath($request->getSession(), self::FIREWALL, $path);
        }
    }

    /**
     * Chemin interne uniquement : refuse les URL absolues et « //domaine » (redirection ouverte)
     * ainsi que les pages d'authentification.
     *
     * @param string $path
     * @return bool
     */
    public function isSafe(string $path): bool
    {
        if (strlen($path) > 2048 || !preg_match('#^/(?![/\\\\])[^\x00-\x1F\x7F]*$#', $path)) {
            return false;
        }

        $pathOnly = (string) parse_url($path, PHP_URL_PATH);

        foreach (self::AUTH_PATH_PREFIXES as $prefix) {
            if ($pathOnly === $prefix || str_starts_with($pathOnly, $prefix . '/')) {
                return false;
            }
        }

        return true;
    }
}
