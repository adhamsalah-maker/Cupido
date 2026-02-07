<?php

namespace App\Tests\Controller;

use App\Entity\DocumentIdentite;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;


class DocumentIdentiteTest extends WebTestCase {
    private ?EntityManagerInterface $entityManager = null;

    protected function setUp(): void {
        parent::setUp();
        $this->entityManager = null;
    }

    /**
     * Initialize the database schema after client is created
     */
    private function initializeDatabase($client): void {
        $this->entityManager = $client->getContainer()->get('doctrine')->getManager();

        $schemaTool = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }

    /**
     * Setup test environment with client and database
     */
    private function setupTestEnvironment(): KernelBrowser {
        $client = static::createClient();
        $this->initializeDatabase($client);

        return $client;
    }

    /**
     * Setup complete test environment with client, database, user, and session
     */
    private function setupTestEnvironmentWithUser(): array {
        $client = $this->setupTestEnvironment();
        $user   = $this->createUserAwaitingDocument();
        $this->setupRegistrationSession($client, $user);

        return [$client, $user];
    }

    /**
     * Test all valid documents (inside `good` folder)
     *
     * Description: Verifies that valid documents are accepted and properly saved to the database with the correct document type
     *
     * Expected behavior: Redirect to /signin after successful upload
     */
    #[DataProvider(methodName: 'validDocumentsProvider')]
    public function testValidDocumentsAreAccepted(string $documentType, string $fixturePath): void {
        [$client] = $this->setupTestEnvironmentWithUser();

        $file = $this->loadFixtureFile($fixturePath);

        $this->submitDocumentUploadForm($client, $documentType, $file);

        $this->assertResponseRedirects('/signin');

        // Verify the document type was saved correctly
        $documentRepo = $this->entityManager->getRepository(DocumentIdentite::class);
        $document     = $documentRepo->findOneBy([]);

        $this->assertNotNull($document);
        $this->assertEquals($documentType, $document->getTypeDocument());
    }

    /**
     * Test that all invalid files are rejected
     *
     * Description: Verifies that invalid files are rejected
     *
     * Expected behavior: Unprocessable response
     */
    #[DataProvider(methodName: 'invalidFileProvider')]
    public function testInvalidFilesAreRejected(string $fixturePath): void {
        [$client] = $this->setupTestEnvironmentWithUser();

        $file = $this->loadFixtureFile($fixturePath);

        $this->submitDocumentUploadForm($client, 'CNI', $file);

        $this->assertResponseIsUnprocessable();
    }

    /**
     * Test upload without file
     *
     * Description: Verifies that submitting the form without attaching a file is rejected.
     *
     * Expected behavior: Unprocessable
     */
    public function testUploadWithoutFile(): void {
        [$client] = $this->setupTestEnvironmentWithUser();

        $crawler = $client->request('GET', '/register/identity');
        $form = $crawler->selectButton('Transmettre le document')->form([
            'document_identite_upload[typeDocument]' => 'CNI',
        ]);

        $client->submit($form);

        $this->assertResponseIsUnprocessable();
    }

    /**
     * Test upload without selecting document type
     *
     * Description: Verifies that submitting the form without selecting a document type (CNI, PASSEPORT, or PERMIS) is handled properly
     *
     * Expected behavior: redirect to /signin
     * TODO: This test should fail and return 422, not redirect to signin
     */
    public function testUploadWithoutDocumentType(): void {
        [$client] = $this->setupTestEnvironmentWithUser();

        $file = $this->loadFixtureFile('good/file-front.jpg');

        $crawler = $client->request('GET', '/register/identity');
        $form = $crawler->selectButton('Transmettre le document')->form([
            'document_identite_upload[fichier]' => $file,
        ]);

        $client->submit($form);

        $this->assertResponseRedirects('/signin');
    }

    /**
     * Test access without session
     *
     * Description: Verifies that accessing the identity document upload page without a valid registration session
     * redirects the user back to the registration page.
     *
     * Expected behavior: redirect to /register
     */
    public function testAccessWithoutSession(): void {
        $client = static::createClient();

        $client->request('GET', '/register/identity');

        $this->assertResponseRedirects('/register');
    }

    /**
     * Test access when user status is not EN_ATTENTE_DOC
     *
     * Description: Verifies that users who are not in the EN_ATTENTE_DOC status (ex: ACTIF)
     * cannot access the document upload page and are redirected to home page
     *
     * Expected behavior: redirect to / (home page)
     * TODO: Should redirect to dashboard instead of home
     */
    public function testAccessWithWrongUserStatus(): void {
        $client = $this->setupTestEnvironment();

        // Create user with ACTIF status
        $user = new Utilisateur();
        $user->setPseudo('testuser');
        $user->setEmail('test@example.com');
        $user->setMotDePasse('hashedpassword');
        $user->setAge(25);
        $user->setStatutCompte(Utilisateur::STATUT_ACTIF);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        // Setup session
        $this->setupRegistrationSession($client, $user);

        $client->request('GET', '/register/identity');

        // Should redirect to home page
        $this->assertResponseRedirects('/');
    }

    /**
     * Test that file is actually saved to filesystem
     *
     * Description: Verifies that uploaded identity documents are not only saved to the database but also physically stored
     * in the filesystem at the configured identity_documents_dir
     *
     * Expected behavior: File exists at the path specified in the database record
     */
    public function testFileIsSavedToFilesystem(): void {
        [$client, $user] = $this->setupTestEnvironmentWithUser();

        $file = $this->loadFixtureFile('good/file-front.jpg');
        $this->submitDocumentUploadForm($client, 'CNI', $file);

        // Get the saved document from database
        $documentRepo = $this->entityManager->getRepository(DocumentIdentite::class);
        $document = $documentRepo->findOneBy([]);

        $this->assertNotNull($document);

        // Verify file exists in the identity documents directory
        $identityDocumentsDir = $client->getContainer()->getParameter('identity_documents_dir');
        $savedFilePath        = $identityDocumentsDir . '/' . $document->getPhotoDocument();

        $this->assertFileExists($savedFilePath);
    }


    // ========== HELPER METHODS ==========

    /**
     * Submit document upload form
     */
    private function submitDocumentUploadForm($client, string $documentType, UploadedFile $file): void {
        $crawler = $client->request('GET', '/register/identity');

        $button = $crawler->selectButton('Transmettre le document');
        if ($button->count() === 0) {
            echo "Redirected to: " . $client->getResponse()->headers->get('Location') . "\n";
            $this->fail('Button "Transmettre le document" not found in submitDocumentUploadForm.');
        }

        $form = $button->form([
            'document_identite_upload[typeDocument]' => $documentType,
            'document_identite_upload[fichier]'      => $file,
        ]);

        $client->submit($form);
    }

    /**
     * Create a test user with EN_ATTENTE_DOC status
     */
    private function createUserAwaitingDocument(): Utilisateur {
        $user_random_test_id = substr(bin2hex(random_bytes(4)), 0, 6);

        $user = new Utilisateur();
        $user->setPseudo('test_' . $user_random_test_id);
        $user->setEmail('test_' . $user_random_test_id . '@test.com');
        $user->setMotDePasse('test123!');
        $user->setAge(20);
        $user->setGenre('HOMME');
        $user->setStatutCompte(Utilisateur::STATUT_EN_ATTENTE_DOC);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    /**
     * Load a fixture file
     */
    private function loadFixtureFile(string $relativePath): UploadedFile {
        $fixturesDir = __DIR__ . '/fixtures/DocumentIdentiteTest';
        $filePath = $fixturesDir . '/' . $relativePath;

        if (!file_exists($filePath)) {
            throw new \RuntimeException("Fixture file not found: {$filePath}");
        }

        $mimeType = mime_content_type($filePath);
        $filename = basename($filePath);

        return new UploadedFile($filePath, $filename, $mimeType, null, true);
    }

    /**
     * Setup registration session for a user
     */
    private function setupRegistrationSession($client, Utilisateur $user): void {
        $container = $client->getContainer();
        $session = $container->get('session.factory')->createSession();
        $session->set('registration_user_id', $user->getId());
        $session->save();

        $cookie = new \Symfony\Component\BrowserKit\Cookie($session->getName(), $session->getId());
        $client->getCookieJar()->set($cookie);
    }

    /**
     * Get fixture files in a given folder ('good' or 'bad')
     *
     * Example: ['good/file-front.jpg']
     */
    private static function discoverFixtureFiles(string $folder): array {
        $fixturesDir = __DIR__ . '/fixtures/DocumentIdentiteTest/' . $folder;
        $fixtures = [];

        if (!is_dir($fixturesDir)) {
            throw new \RuntimeException("Fixtures folder not found: {$fixturesDir}");
        }

        $files = scandir($fixturesDir);
        foreach ($files as $file) {
            if ($file === '.' || $file === '..' || $file === '.DS_Store') {
                continue;
            }

            $filePath = $fixturesDir . '/' . $file;
            if (is_file($filePath)) {
                $relativePath = $folder . '/' . $file;
                $fixtures[$relativePath] = [$relativePath];
            }
        }

        return $fixtures;
    }

    // ========== DATA PROVIDERS ==========

    /**
     * Data provider combining document types and valid files
     *
     * Example: ['CNI', 'good/file-front.jpg']
     */
    public static function validDocumentsProvider(): array {
        $types = ['CNI', 'PASSEPORT', 'PERMIS'];
        $files = self::discoverFixtureFiles('good');
        $combinations = [];

        foreach ($types as $type) {
            foreach ($files as $fileName => $fileData) {
                $combinations["{$type} with {$fileName}"] = [$type, $fileData[0]];
            }
        }

        return $combinations;
    }

    /**
     * Data provider for invalid file uploads (bad/ folder)
     *
     * Example: ['bad/file-front.jpg']
     */
    public static function invalidFileProvider(): array {
        return self::discoverFixtureFiles('bad');
    }
}
