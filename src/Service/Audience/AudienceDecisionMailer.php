<?php

namespace App\Service\Audience;

use App\Entity\AudienceDecision;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;

final class AudienceDecisionMailer
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TransportInterface $transport,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(MAILER_DSN)%')] private readonly string $mailerDsn,
        #[Autowire('%env(default:audience_mail_sender_default:AUDIENCE_MAIL_SENDER)%')] private readonly string $sender,
    ) {
    }

    public function send(AudienceDecision $decision): string
    {
        return $this->em->wrapInTransaction(function () use ($decision): string {
            $request = $decision->getAudienceRequest();
            $this->em->refresh($request, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($decision);
            $latest = $this->em->getRepository(AudienceDecision::class)->findOneBy(['audienceRequest' => $request], ['id' => 'DESC']);
            if ($latest?->getId() !== $decision->getId()) {
                throw new \DomainException('Cette décision a été remplacée par une décision plus récente.');
            }
            if (!in_array($decision->getEmailStatus(), ['pending', 'failed'], true)) {
                return $decision->getEmailStatus();
            }
            if (str_starts_with($this->mailerDsn, 'null:')) {
                $decision->setEmailStatus('failed');
                return 'failed';
            }
            $label = match ($decision->getAction()) {
                'accepted' => 'acceptée',
                'rejected' => 'refusée',
                'postponed' => 'reportée',
                'cancelled' => 'annulée',
            };
            $text = sprintf("Votre demande d’audience %s a été %s.", $request->getReference(), $label);
            if ($decision->getScheduledAt()) {
                $text .= "\nDate et heure : ".$decision->getScheduledAt()->format('d/m/Y H:i').".";
            }
            if ($decision->getReason()) {
                $text .= "\nPrécision : ".$decision->getReason();
            }
            try {
                $this->transport->send((new Email())->from($this->sender)->to($decision->getRecipientEmail())
                    ->subject('Décision concernant votre demande d’audience')->text($text));
                $decision->setEmailStatus('sent');
            } catch (TransportExceptionInterface $exception) {
                $this->logger->error('Envoi de la décision d’audience impossible.', ['exception' => $exception, 'decision' => $decision->getId()]);
                $decision->setEmailStatus('failed');
            }
            return $decision->getEmailStatus();
        });
    }
}
