<?php
// src/Enum/ValidationActionEnum.php
namespace App\Enum;

enum ValidationActionEnum: string
{
    case VALIDATE  = 'validate';
    case REJECT    = 'reject';
    case CREATE    = 'create';
    case UPDATE    = 'update';
    case SUBMIT    = 'submit';
    case COMMENT   = 'comment';
    case RESET     = 'reset';
    case ARCHIVE   = 'archive';
    case UNARCHIVE = 'unarchive';
    case VERSION   = 'version';
    case RESTORE   = 'restore';
    case ATTACHMENT = 'attachment';
    case AI        = 'ai';
    case DOWNLOAD  = 'download';
    case DISPATCH  = 'dispatch';
    case OPINION   = 'opinion';
    case SIGN      = 'sign';
    case EXECUTE   = 'execute';
    case SHARE     = 'share';
    case UNSHARE   = 'unshare';

    public function label(): string
    {
        return match ($this) {
            self::VALIDATE  => 'Étape validée',
            self::REJECT    => 'Document rejeté',
            self::CREATE    => 'Document créé',
            self::UPDATE    => 'Document modifié',
            self::SUBMIT    => 'Soumis au circuit',
            self::COMMENT   => 'Commentaire',
            self::RESET     => 'Remis en brouillon',
            self::ARCHIVE   => 'Archivé',
            self::UNARCHIVE => 'Désarchivé',
            self::VERSION   => 'Nouvelle version du fichier',
            self::RESTORE   => 'Version restaurée',
            self::ATTACHMENT => 'Annexe',
            self::AI        => 'Analyse IA',
            self::DOWNLOAD  => 'Téléchargement',
            self::DISPATCH  => 'Courrier orienté',
            self::OPINION   => 'Avis donné',
            self::SIGN      => 'Document signé',
            self::EXECUTE   => 'Document exécuté',
            self::SHARE     => 'Document partagé',
            self::UNSHARE   => 'Partage retiré',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::VALIDATE  => 'fa-circle-check',
            self::REJECT    => 'fa-circle-xmark',
            self::CREATE    => 'fa-file-circle-plus',
            self::UPDATE    => 'fa-pen',
            self::SUBMIT    => 'fa-paper-plane',
            self::COMMENT   => 'fa-comment',
            self::RESET     => 'fa-rotate-left',
            self::ARCHIVE   => 'fa-box-archive',
            self::UNARCHIVE => 'fa-box-open',
            self::VERSION   => 'fa-code-branch',
            self::RESTORE   => 'fa-clock-rotate-left',
            self::ATTACHMENT => 'fa-paperclip',
            self::AI        => 'fa-wand-magic-sparkles',
            self::DOWNLOAD  => 'fa-download',
            self::DISPATCH  => 'fa-diagram-project',
            self::OPINION   => 'fa-comments',
            self::SIGN      => 'fa-signature',
            self::EXECUTE   => 'fa-list-check',
            self::SHARE     => 'fa-share-nodes',
            self::UNSHARE   => 'fa-link-slash',
        };
    }
}
