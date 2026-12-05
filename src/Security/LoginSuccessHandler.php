<?php

namespace App\Security;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Authentication\DefaultAuthenticationSuccessHandler;
use Symfony\Component\Security\Http\HttpUtils;
use Symfony\Component\Security\Http\ParameterBagUtils;

/**
 * Redirection après connexion, comme celle de Symfony, mais sans redirection ouverte.
 *
 * Le gestionnaire par défaut suit `_target_path` (lu jusque dans l'URL du formulaire) dès qu'il
 * commence par « / » ou « http » : `/login?_target_path=//site-pirate` renverrait la victime,
 * une fois connectée, vers un site tiers. Ici, une valeur non sûre (cf. LoginTargetPath::isSafe)
 * est ignorée ; on retombe alors sur la page mémorisée en session, puis sur default_target_path.
 */
final class LoginSuccessHandler extends DefaultAuthenticationSuccessHandler
{
    /**
     * @param HttpUtils $httpUtils
     * @param LoginTargetPath $loginTargetPath
     * @param LoggerInterface|null $logger
     */
    public function __construct(
        HttpUtils $httpUtils,
        private readonly LoginTargetPath $loginTargetPath,
        ?LoggerInterface $logger = null,
    ) {
        parent::__construct($httpUtils, [], $logger);
    }

    /**
     * @param Request $request
     * @return string
     */
    protected function determineTargetUrl(Request $request): string
    {
        $parameter = $this->options['target_path_parameter'];
        $target = ParameterBagUtils::getRequestParameterValue($request, $parameter);

        if ($target !== null && !(is_string($target) && $this->loginTargetPath->isSafe($target))) {
            $this->logger?->warning('Paramètre de retour après connexion ignoré : cible non sûre.', [
                'target' => $target,
            ]);
            $request->attributes->remove($parameter);
            $request->query->remove($parameter);
            $request->request->remove($parameter);
        }

        return parent::determineTargetUrl($request);
    }
}
