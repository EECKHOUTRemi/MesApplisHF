<?php

namespace App\Security\Voter;

use App\Entity\MaCuisine\Recipe;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Autorise la modification et la suppression d'une recette : réservées à son auteur
 * et aux administrateurs. Un visiteur anonyme est refusé, et donc redirigé vers /login.
 *
 * @extends Voter<string, Recipe>
 */
final class RecipeVoter extends Voter
{
    public const EDIT = 'RECIPE_EDIT';
    public const DELETE = 'RECIPE_DELETE';

    /**
     * @param AccessDecisionManagerInterface $accessDecisionManager
     */
    public function __construct(private readonly AccessDecisionManagerInterface $accessDecisionManager)
    {
    }

    /**
     * @param string $attribute
     * @param mixed $subject
     * @return bool
     */
    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::EDIT, self::DELETE], true)
            && $subject instanceof Recipe;
    }

    /**
     * @param string $attribute
     * @param mixed $subject
     * @param TokenInterface $token
     * @param Vote|null $vote
     * @return bool
     */
    protected function voteOnAttribute(
        string $attribute,
        mixed $subject,
        TokenInterface $token,
        ?Vote $vote = null,
    ): bool {
        $user = $token->getUser();

        if (!$user instanceof User) {
            $vote?->addReason('Vous devez être connecté pour modifier une recette.');

            return false;
        }

        if ($this->accessDecisionManager->decide($token, ['ROLE_ADMIN'])) {
            return true;
        }

        $author = $subject->getAuthor();
        if ($author !== null && $author->getId() === $user->getId()) {
            return true;
        }

        $vote?->addReason('Seul l\'auteur de cette recette peut la modifier ou la supprimer.');

        return false;
    }
}
