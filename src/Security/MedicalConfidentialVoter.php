<?php

namespace App\Security;

use App\Service\Sms\CurrentDoctor;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;


final class MedicalConfidentialVoter extends Voter
{
    public const VIEW = 'SMS_CONFIDENTIAL_VIEW';

    public function __construct(private readonly CurrentDoctor $currentDoctor)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::VIEW === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $this->currentDoctor->get() !== null;
    }
}
