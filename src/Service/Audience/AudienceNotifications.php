<?php

namespace App\Service\Audience;

use App\Entity\AudienceNotification;
use App\Entity\AudienceRequest;
use App\Entity\Employee;
use App\Enum\AudienceRecipientTypeEnum;
use App\Enum\UserStatusEnum;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class AudienceNotifications
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TransportInterface $transport,
        private readonly LoggerInterface $logger,
        private readonly UrlGeneratorInterface $urls,
        #[Autowire('%env(MAILER_DSN)%')]
        private readonly string $mailerDsn,
        #[Autowire('%env(default:audience_mail_sender_default:AUDIENCE_MAIL_SENDER)%')]
        private readonly string $sender,
    ) {
    }

    /**
     * Décisionnaires à notifier : le décisionnaire du VIP, ou le responsable et
     * le secrétaire du département. Pour un département, celui qui est
     * joignable est notifié même si l'autre manque (l'absence est journalisée).
     *
     * @return list<Employee>|null null si personne n'est joignable
     */
    public function recipients(AudienceRequest $request): ?array
    {
        $employees = match ($request->getRecipientType()) {
            AudienceRecipientTypeEnum::DEPARTMENT => [
                'responsable' => $request->getRecipientDepartment()?->getManager(),
                'secrétaire' => $request->getRecipientDepartment()?->getSecretary(),
            ],
            AudienceRecipientTypeEnum::VIP => ['décisionnaire' => $request->getRecipientVip()?->getAudienceDecisionMaker()],
            default => [],
        };
        $recipients = [];
        $missing = [];
        foreach ($employees as $role => $employee) {
            if (!$employee instanceof Employee || !self::isReachable($employee)) {
                $missing[] = $role;
                continue;
            }
            $recipients[$employee->getId()] = $employee;
        }
        if ($missing !== [] && $recipients !== []) {
            $this->logger->warning('Destinataire d’audience incomplet : seul le décisionnaire joignable est notifié.', [
                'audience' => $request->getId(), 'manquant' => $missing,
            ]);
        }

        return $recipients === [] ? null : array_values($recipients);
    }

    private function message(AudienceRequest $request, AudienceNotification $notification): string
    {
        $requester = trim(($request->getRequester()?->getLastName() ?? $request->getRequesterLastName()).' '.$request->getRequesterFirstName());
        $lines = [
            sprintf('Une nouvelle demande d’audience (%s) vous est destinée.', $request->getReference()),
            '',
            'Demandeur : '.($requester !== '' ? $requester : 'non renseigné')
                .($request->getRequesterOrganizationName() ? ' ('.$request->getRequesterOrganizationName().')' : ''),
            'Objet : '.$request->getSubject(),
            'Destinataire : '.($request->getRecipientName() ?? $request->getRecipientVip()?->getName() ?? $request->getRecipientDepartment()?->getName() ?? '—'),
        ];
        if ($request->getRequestedDate()) {
            $lines[] = 'Date souhaitée : '.$request->getRequestedDate()->format('d/m/Y');
        }
        $lines[] = '';
        $lines[] = 'Pour accepter, reporter ou refuser cette demande, connectez-vous à l’application :';
        $lines[] = $this->urls->generate('audience_notification_show', ['id' => $notification->getId()], UrlGeneratorInterface::ABSOLUTE_URL);

        return implode("\n", $lines);
    }

    /** Compte actif, avec mot de passe (peut se connecter) et e-mail valide. */
    public static function isReachable(Employee $employee): bool
    {
        return $employee->getStatus() === UserStatusEnum::ACTIVE
            && $employee->getPassword()
            && filter_var($employee->getEmail(), FILTER_VALIDATE_EMAIL);
    }

    public function prepare(AudienceRequest $request): void
    {
        $recipients = $this->recipients($request);
        $request->setNotificationState($recipients === null ? 'configuration_error' : 'pending');
        foreach ($recipients ?? [] as $recipient) {
            $this->em->persist(new AudienceNotification($request, $recipient));
        }
    }

    public function retry(AudienceRequest $request): string
    {
        return $this->em->wrapInTransaction(function () use ($request): string {
            $this->em->refresh($request, LockMode::PESSIMISTIC_WRITE);
            $recipients = $this->recipients($request);
            if ($recipients === null) {
                $request->setNotificationState('configuration_error');
                return 'configuration_error';
            }

            $notifications = $this->em->getRepository(AudienceNotification::class)->findBy(['audienceRequest' => $request]);
            $byRecipient = [];
            foreach ($notifications as $notification) {
                $byRecipient[$notification->getRecipient()->getId()] = $notification;
            }
            $failed = false;
            foreach ($recipients as $recipient) {
                $notification = $byRecipient[$recipient->getId()] ?? new AudienceNotification($request, $recipient);
                $this->em->persist($notification);
                if ($notification->getEmailStatus() === 'sent') {
                    continue;
                }
                if (str_starts_with($this->mailerDsn, 'null:')) {
                    $notification->markFailed();
                    $failed = true;
                    continue;
                }
                if ($notification->getId() === null) {
                    // L'identifiant est nécessaire au lien vers la notification.
                    $this->em->flush();
                }
                try {
                    $this->transport->send((new Email())
                        ->from($this->sender)
                        ->to($recipient->getEmail())
                        ->subject('Nouvelle demande d’audience '.$request->getReference())
                        ->text($this->message($request, $notification)));
                    $notification->markSent();
                } catch (TransportExceptionInterface $exception) {
                    $this->logger->error('Notification d’audience impossible.', ['exception' => $exception, 'audience' => $request->getId(), 'recipient' => $recipient->getId()]);
                    $notification->markFailed();
                    $failed = true;
                }
            }
            $request->setNotificationState($failed ? 'failed' : 'sent');

            return $request->getNotificationState();
        });
    }
}
