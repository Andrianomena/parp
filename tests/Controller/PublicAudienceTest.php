<?php

namespace App\Tests\Controller;

use App\Entity\AudienceAttachment;
use App\Entity\AudienceRequest;
use App\Entity\Person;
use App\Entity\Organization;
use App\Entity\Department;
use App\Entity\Vip;
use App\Enum\AudienceRecipientTypeEnum;
use App\Enum\AudienceRequestSourceEnum;
use App\Enum\OrganizationTypeEnum;
use App\Enum\IdentityDocumentTypeEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

final class PublicAudienceTest extends WebTestCase
{
    use InteractsWithLiveComponents;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private string $number;
    private array $temporaryFiles = [];
    private int $departmentId;
    private int $organizationId;
    private int $vipId;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->number = 'TEST'.strtoupper(bin2hex(random_bytes(6)));
        $department = (new Department())->setName($this->number)->setAbbreviation(substr($this->number, 0, 20));
        $organization = (new Organization())->setName('Association test')->setType(OrganizationTypeEnum::ASSOCIATION);
        $vip = (new Vip())->setName('VIP test');
        $this->em->persist($department);
        $this->em->persist($organization);
        $this->em->persist($vip);
        $this->em->flush();
        $this->departmentId = $department->getId();
        $this->organizationId = $organization->getId();
        $this->vipId = $vip->getId();
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $requests = $this->em->getRepository(AudienceRequest::class)->findBy(['requesterIdentityDocumentNumber' => $this->number]);
        $person = $this->em->getRepository(Person::class)->findOneBy(['identityDocumentNumber' => $this->number]);
        if ($person) {
            array_push($requests, ...$this->em->getRepository(AudienceRequest::class)->findBy(['requester' => $person]));
        }
        $removed = [];
        foreach ($requests as $request) {
            if (isset($removed[$request->getId()])) {
                continue;
            }
            $removed[$request->getId()] = true;
            foreach ($this->em->getRepository(AudienceAttachment::class)->findBy(['audienceRequest' => $request]) as $attachment) {
                $path = static::getContainer()->getParameter('kernel.project_dir').DIRECTORY_SEPARATOR.'var'.DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'audience'.DIRECTORY_SEPARATOR.$attachment->getFilePath();
                if (is_file($path)) {
                    unlink($path);
                }
                $this->em->remove($attachment);
            }
            $this->em->remove($request);
        }
        if ($removed !== []) {
            $this->em->flush();
        }
        if ($person) {
            $this->em->remove($person);
            $this->em->flush();
        }
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        foreach ([Department::class => $this->departmentId, Organization::class => $this->organizationId, Vip::class => $this->vipId] as $class => $id) {
            $item = $this->em->find($class, $id);
            if ($item) {
                $this->em->remove($item);
            }
        }
        $this->em->flush();
        parent::tearDown();
    }

    private function upload(string $content, string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'audtest');
        file_put_contents($path, $content);
        $this->temporaryFiles[] = $path;

        return new UploadedFile($path, $name, null, null, true);
    }

    private function submit(array $overrides = [], array $files = []): void
    {
        $data = array_replace_recursive([
            'identity' => [
                'lastName' => 'TESTAUDIENCE',
                'firstName' => 'Test',
                'identityDocumentType' => 'national_id',
                'identityDocumentNumber' => $this->number,
                'email' => 'audience@example.test',
                'phone' => '0341234567',
            ],
            'requesterKind' => 'organization',
            'organizationName' => 'Association test',
            'numberOfPeople' => '2',
            'subject' => 'Demande de rendez-vous',
            'category' => 'partnership',
            'description' => 'Présentation',
            'recipientType' => 'department',
            'recipientDepartment' => (string) $this->departmentId,
            'requestedDate' => '2030-01-03',
        ], $overrides);
        foreach ($data as $key => $value) {
            if ($value === null) {
                unset($data[$key]);
            }
        }

        $component = $this->createLiveComponent('AudienceRequestFormComponent', client: $this->client);
        $requester = [
            'identity' => $data['identity'] ?? [],
            'requesterKind' => $data['requesterKind'] ?? '',
        ];
        foreach (['organizationName', 'numberOfPeople'] as $field) {
            if (array_key_exists($field, $data)) {
                $requester[$field] = $data[$field];
            }
        }
        $token = $data['_token'] ?? null;
        $this->step($component, 'requester', $requester, is_string($token) ? $token : null);
        if ($this->stopped()) {
            return;
        }
        $this->step($component, 'request', [
            'subject' => $data['subject'] ?? '',
            'category' => $data['category'] ?? '',
            'description' => $data['description'] ?? '',
            'requestedDate' => $data['requestedDate'] ?? '',
        ]);
        if ($this->stopped()) {
            return;
        }
        $recipient = ['recipientType' => $data['recipientType'] ?? ''];
        foreach (['recipientDepartment', 'recipientVip'] as $field) {
            if (array_key_exists($field, $data)) {
                $recipient[$field] = $data[$field];
            }
        }
        $this->step($component, 'recipient', $recipient);
        if ($this->stopped()) {
            return;
        }
        $this->step($component, 'documents', [], null, $files);
        if ($this->stopped()) {
            return;
        }
        $component->call('navigate', ['button' => 'finish']);
    }

    /** @param array<string, mixed> $values
     *  @param list<\Symfony\Component\HttpFoundation\File\UploadedFile> $files
     */
    private function step(\Symfony\UX\LiveComponent\Test\TestLiveComponent $component, string $name, array $values, ?string $token = null, array $files = []): void
    {
        $payload = [$name => $values];
        if ($token !== null) {
            $payload['_token'] = $token;
        }
        $component->submitForm(['public_audience_request' => $payload]);
        $uploaded = $files === [] ? [] : ['public_audience_request' => ['documents' => ['uploads' => $files]]];
        $component->call('navigate', ['button' => 'next'], $uploaded);
    }

    private function stopped(): bool
    {
        $response = $this->client->getResponse();
        if ($response->isRedirection()) {
            return true;
        }
        $content = (string) $response->getContent();

        return str_contains($content, 'invalid-feedback')
            || str_contains($content, 'CSRF')
            || str_contains($content, 'jeton');
    }

    public function testAnonymousSubmissionWithSeveralFiles(): void
    {
        $this->submit([], [$this->upload("%PDF-1.4\n%%EOF", 'one.pdf'), $this->upload("%PDF-1.4\n%%EOF", 'two.pdf')]);
        self::assertResponseRedirects('/demande-d-audience/confirmation');
        $this->em->clear();
        $person = $this->em->getRepository(Person::class)->findOneBy(['identityDocumentNumber' => $this->number]);
        self::assertNull($person);
        $request = $this->em->getRepository(AudienceRequest::class)->findOneBy(['requesterIdentityDocumentNumber' => $this->number]);
        self::assertNotNull($request);
        self::assertSame('draft', $request->getStatus());
        self::assertNull($request->getRequester());
        self::assertNull($request->getOrganization());
        self::assertSame('TESTAUDIENCE', $request->getRequesterLastName());
        self::assertSame(AudienceRequestSourceEnum::ONLINE, $request->getSource());
        self::assertSame(AudienceRecipientTypeEnum::DEPARTMENT, $request->getRecipientType());
        self::assertSame('Association test', $request->getRequesterOrganizationName());
        self::assertNull($request->getIdentityVerification());
        self::assertSame('configuration_error', $request->getNotificationState());
        self::assertSame('audience@example.test', $request->getRequesterEmail());
        $attachments = $this->em->getRepository(AudienceAttachment::class)->findBy(['audienceRequest' => $request]);
        self::assertCount(2, $attachments);
        foreach ($attachments as $attachment) {
            self::assertFileExists(static::getContainer()->getParameter('kernel.project_dir').'/var/uploads/audience/'.$attachment->getFilePath());
        }
        $this->client->followRedirect();
        self::assertSelectorTextContains('strong', $request->getReference());
    }

    public function testExistingPersonIsNeitherRevealedNorModified(): void
    {
        $person = (new Person())->setLastName('TESTAUDIENCE')->setIdentityDocumentNumber($this->number)->setCreatedAt(new \DateTimeImmutable());
        $this->em->persist($person);
        $this->em->flush();
        $id = $person->getId();
        $this->submit();
        self::assertResponseRedirects('/demande-d-audience/confirmation');
        $this->em->clear();
        $person = $this->em->getRepository(Person::class)->find($id);
        self::assertNull($person->getFirstName());
        self::assertNull($person->getEmail());
        $request = $this->em->getRepository(AudienceRequest::class)->findOneBy(['requesterIdentityDocumentNumber' => $this->number]);
        self::assertNull($request->getRequester());
        self::assertSame('Test', $request->getRequesterFirstName());
    }

    public function testInvalidFilesAndFormAreRejected(): void
    {
        $this->submit(['organizationName' => '', 'subject' => ''], [$this->upload('not a pdf', 'file.pdf')]);
        self::assertSelectorExists('.invalid-feedback');
        self::assertNull($this->em->getRepository(Person::class)->findOneBy(['identityDocumentNumber' => $this->number]));

        $files = [];
        for ($i = 0; $i < 6; ++$i) {
            $files[] = $this->upload("%PDF-1.4\n%%EOF", 'file.pdf');
        }
        $this->submit([], $files);
        self::assertSelectorTextContains('body', 'maximum 5 fichiers');
        self::assertNull($this->em->getRepository(Person::class)->findOneBy(['identityDocumentNumber' => $this->number]));
    }

    public function testFiveFilesIncludingOneAtSizeLimitAreAccepted(): void
    {
        if (UploadedFile::getMaxFilesize() < 5000000) {
            self::markTestSkipped('Ce test nécessite upload_max_filesize=5M et post_max_size=26M.');
        }
        $files = [$this->upload("%PDF-1.4\n".str_repeat('a', 4999991), 'large.pdf')];
        for ($i = 0; $i < 4; ++$i) {
            $files[] = $this->upload("%PDF-1.4\n%%EOF", 'small.pdf');
        }
        $this->submit([], $files);
        self::assertResponseRedirects('/demande-d-audience/confirmation');
        $this->em->clear();
        $request = $this->em->getRepository(AudienceRequest::class)->findOneBy(['requesterIdentityDocumentNumber' => $this->number]);
        self::assertCount(5, $this->em->getRepository(AudienceAttachment::class)->findBy(['audienceRequest' => $request]));
    }

    public function testFileLargerThanFiveMegabytesIsRejected(): void
    {
        if (UploadedFile::getMaxFilesize() < 5000001) {
            self::markTestSkipped('Ce test nécessite upload_max_filesize=5M et post_max_size=26M.');
        }
        $this->submit([], [$this->upload("%PDF-1.4\n".str_repeat('a', 4999992), 'large.pdf')]);
        self::assertSelectorExists('.invalid-feedback');
        self::assertNull($this->em->getRepository(Person::class)->findOneBy(['identityDocumentNumber' => $this->number]));
    }

    public function testUnsupportedFileIsRejected(): void
    {
        $this->submit([], [$this->upload('not a pdf', 'file.pdf')]);
        self::assertSelectorTextContains('body', 'Formats acceptés');
        self::assertNull($this->em->getRepository(Person::class)->findOneBy(['identityDocumentNumber' => $this->number]));
    }

    public function testCsrfIsRejectedAndADifferentNameDoesNotRevealTheDirectory(): void
    {
        $this->submit(['_token' => 'invalid']);
        self::assertResponseIsSuccessful();
        self::assertNull($this->em->getRepository(Person::class)->findOneBy(['identityDocumentNumber' => $this->number]));

        $person = (new Person())->setLastName('OTHERNAME')->setIdentityDocumentNumber($this->number)->setCreatedAt(new \DateTimeImmutable());
        $this->em->persist($person);
        $this->em->flush();
        $this->submit();
        self::assertResponseRedirects('/demande-d-audience/confirmation');
        self::assertStringNotContainsString('OTHERNAME', (string) $this->client->getResponse()->getContent());
        $this->em->clear();
        $person = $this->em->getRepository(Person::class)->findOneBy(['identityDocumentNumber' => $this->number]);
        self::assertSame('OTHERNAME', $person->getLastName());
        $request = $this->em->getRepository(AudienceRequest::class)->findOneBy(['requesterIdentityDocumentNumber' => $this->number]);
        self::assertSame('draft', $request->getStatus());
        self::assertNull($request->getRequester());
        self::assertSame('TESTAUDIENCE', $request->getRequesterLastName());
    }

    public function testOrganizationNameIsTypedAndDirectoryStaysHidden(): void
    {
        $live = $this->createLiveComponent('AudienceRequestFormComponent', client: $this->client);
        $person = (new Person())->setLastName('PRIVATEAUDIENCE')->setFirstName('PrivateName')
            ->setIdentityDocumentType(IdentityDocumentTypeEnum::NATIONAL_ID)
            ->setIdentityDocumentNumber($this->number)->setEmail('private@example.test')->setCreatedAt(new \DateTimeImmutable());
        $this->em->persist($person);
        $this->em->flush();
        $live->submitForm(['public_audience_request' => ['requester' => ['requesterKind' => 'organization']]]);
        $html = $live->render()->toString();
        self::assertSame(0, $live->render()->crawler()->filter('select[name="public_audience_request[requester][organization]"]')->count());
        self::assertSame(1, $live->render()->crawler()->filter('input[name="public_audience_request[requester][organizationName]"]')->count());
        self::assertStringNotContainsString('PrivateName', $html);
        self::assertStringNotContainsString('private@example.test', $html);
        self::assertStringNotContainsString('Retrouver mes informations', $html);
        $live->submitForm(['public_audience_request' => ['requester' => [
            'identity' => ['lastName' => 'TESTAUDIENCE', 'identityDocumentType' => 'national_id', 'identityDocumentNumber' => $this->number],
            'requesterKind' => 'organization',
            'organizationName' => 'Association test',
            'numberOfPeople' => '2',
        ]]]);
        $live->call('navigate', ['button' => 'next']);
        $live->submitForm(['public_audience_request' => ['request' => ['subject' => 'Demande', 'category' => 'partnership']]]);
        $live->call('navigate', ['button' => 'next']);
        $live->submitForm(['public_audience_request' => ['recipient' => ['recipientType' => 'vip']]]);
        self::assertSame(1, $live->render()->crawler()->filter('select[name="public_audience_request[recipient][recipientVip]"]')->count());
        self::assertSame(0, $live->render()->crawler()->filter('select[name="public_audience_request[recipient][recipientDepartment]"]')->count());
    }

    public function testVipAndInvalidRecipientChoices(): void
    {
        $this->submit(['recipientType' => 'vip', 'recipientDepartment' => null, 'recipientVip' => (string) $this->vipId]);
        self::assertResponseRedirects('/demande-d-audience/confirmation');
        $request = $this->em->getRepository(AudienceRequest::class)->findOneBy(['requesterIdentityDocumentNumber' => $this->number]);
        self::assertSame($this->vipId, $request->getRecipientVip()->getId());
        foreach (['employee', 'other', 'invalid'] as $type) {
            $this->submit(['recipientType' => $type]);
            self::assertSelectorExists('.invalid-feedback');
        }
        $this->submit(['recipientDepartment' => '999999999']);
        self::assertSelectorExists('.invalid-feedback');
    }
}
