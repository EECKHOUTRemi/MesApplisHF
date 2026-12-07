<?php

namespace App\Tests\Functional;

use App\Tests\Captcha\FakeTurnstileResponseFactory;

/**
 * Teste les flux d'authentification : affichage des pages, connexion valide/invalide,
 * inscription avec hachage du mot de passe et envoi d'e-mail de vérification.
 */
class SecurityControllerTest extends AppWebTestCase
{
    public function testLoginPageIsPublic(): void
    {
        $this->client->request('GET', '/login');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Connexion');
    }

    public function testRegisterPageIsPublic(): void
    {
        $this->client->request('GET', '/register');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Inscription');
    }

    public function testLoginWithInvalidCredentialsShowsError(): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', [
            '_username' => 'inconnu@test.local',
            '_password' => 'mauvais-mot-de-passe',
        ]);

        $this->assertResponseRedirects('/login');
        $this->client->followRedirect();
        $this->assertSelectorExists('.alert-danger');
    }

    public function testLoginWithValidCredentialsRedirectsToMaCuisine(): void
    {
        $user = $this->createUser(password: 'S3cret!!');

        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', [
            '_username' => $user->getEmail(),
            '_password' => 'S3cret!!',
        ]);

        $this->assertResponseRedirects();
        $crawler = $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSame('/macuisine', parse_url($crawler->getUri(), PHP_URL_PATH));
    }

    public function testRegistrationCreatesUserWithHashedPassword(): void
    {
        $email = uniqid('inscrit.', true) . '@test.local';

        $this->client->request('GET', '/register');
        $this->client->submitForm("S'inscrire", [
            'registration_form[email]' => $email,
            'registration_form[username]' => uniqid('insc.', true),
            'registration_form[plainPassword]' => 'MotDePasse123',
            'registration_form[captcha]' => FakeTurnstileResponseFactory::VALID_TOKEN,
        ]);

        // L'utilisateur doit confirmer son e-mail avant de pouvoir se connecter.
        $this->assertResponseRedirects('/login');

        $user = $this->em()->getRepository(\App\Entity\User::class)->findOneBy(['email' => $email]);
        $this->assertNotNull($user, "L'utilisateur doit exister après l'inscription");
        $this->assertNotSame('MotDePasse123', $user->getPassword(), 'Le mot de passe doit être haché');
        $this->assertFalse($user->isVerified(), "L'e-mail n'est pas encore vérifié à l'inscription");
        $this->assertContains('ROLE_USER', $user->getRoles());
    }

    public function testRegistrationWithInvalidCaptchaIsRejected(): void
    {
        $email = uniqid('robot.', true) . '@test.local';

        $this->client->request('GET', '/register');
        $this->client->submitForm("S'inscrire", [
            'registration_form[email]' => $email,
            'registration_form[username]' => uniqid('robot.', true),
            'registration_form[plainPassword]' => 'MotDePasse123',
            'registration_form[captcha]' => 'jeton-invalide',
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.invalid-feedback', 'La vérification anti-robot a échoué');
        $this->assertEmailCount(0);
        $this->assertNull(
            $this->em()->getRepository(\App\Entity\User::class)->findOneBy(['email' => $email]),
            "Aucun compte ne doit être créé sans captcha valide"
        );
    }

    public function testRegistrationSendsVerificationEmail(): void
    {
        $this->client->request('GET', '/register');
        $this->client->submitForm("S'inscrire", [
            'registration_form[email]' => uniqid('inscrit.', true) . '@test.local',
            'registration_form[username]' => uniqid('insc.', true),
            'registration_form[plainPassword]' => 'MotDePasse123',
            'registration_form[captcha]' => FakeTurnstileResponseFactory::VALID_TOKEN,
        ]);

        $this->assertEmailCount(1);
    }

    public function testRegistrationWithAnAlreadyUsedEmailDoesNotCreateASecondAccount(): void
    {
        $existing = $this->createUser();

        $this->client->request('GET', '/register');
        $this->client->submitForm("S'inscrire", [
            'registration_form[email]' => $existing->getEmail(),
            'registration_form[username]' => uniqid('insc.', true),
            'registration_form[plainPassword]' => 'MotDePasse123',
            'registration_form[captcha]' => FakeTurnstileResponseFactory::VALID_TOKEN,
        ]);

        // La réponse reste identique à une inscription réussie : elle ne doit pas
        // laisser deviner qu'un compte existe déjà pour cette adresse.
        $this->assertResponseRedirects('/login');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-success', 'Votre compte a été créé');

        $accounts = $this->em()->getRepository(\App\Entity\User::class)->findBy(['email' => $existing->getEmail()]);
        $this->assertCount(1, $accounts, "Aucun second compte ne doit être créé pour un e-mail déjà utilisé");
    }

    public function testRegistrationWithAnAlreadyUsedEmailNotifiesTheAccountOwnerInstead(): void
    {
        $existing = $this->createUser();

        $this->client->request('GET', '/register');
        $this->client->submitForm("S'inscrire", [
            'registration_form[email]' => $existing->getEmail(),
            'registration_form[username]' => uniqid('insc.', true),
            'registration_form[plainPassword]' => 'MotDePasse123',
            'registration_form[captcha]' => FakeTurnstileResponseFactory::VALID_TOKEN,
        ]);

        // Pas d'e-mail de confirmation (aucun compte créé), mais une alerte à l'adresse existante.
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(\Symfony\Component\Mime\RawMessage::class, $email);
        $this->assertEmailSubjectContains($email, 'Tentative de création de compte');
        $this->assertEmailAddressContains($email, 'To', $existing->getEmail());
    }

    public function testRegistrationWithAnAlreadyUsedUsernameIsRejected(): void
    {
        $existing = $this->createUser();

        $this->client->request('GET', '/register');
        $this->client->submitForm("S'inscrire", [
            'registration_form[email]' => uniqid('inscrit.', true) . '@test.local',
            'registration_form[username]' => $existing->getUsername(),
            'registration_form[plainPassword]' => 'MotDePasse123',
            'registration_form[captcha]' => FakeTurnstileResponseFactory::VALID_TOKEN,
        ]);

        // Contrairement à l'e-mail, le nom d'utilisateur n'est pas sensible : le
        // formulaire peut donc afficher l'erreur de validation habituelle.
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains(
            '.invalid-feedback',
            'Un compte avec le meme nom d\'utilisateur existe déjà.'
        );
        $this->assertEmailCount(0);
    }

    public function testUnverifiedUserCannotLoginAndReceivesNewEmail(): void
    {
        $user = $this->createUser(password: 'S3cret!!', isVerified: false);

        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', [
            '_username' => $user->getEmail(),
            '_password' => 'S3cret!!',
        ]);

        // Connexion refusée : retour sur /login et nouvel e-mail de confirmation envoyé.
        $this->assertResponseRedirects('/login');
        $this->assertEmailCount(1);

        $this->client->followRedirect();
        $this->assertSelectorExists('.alert-danger');
    }
}
