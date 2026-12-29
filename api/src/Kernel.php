<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /**
     * Fuseau de l'application : « 8 h » ou « aujourd'hui » s'entendent en France.
     *
     * Fixé ici plutôt que dans le php.ini : c'est une règle métier, elle ne doit
     * pas dépendre du serveur. Les dates sont stockées sans fuseau, donc relues
     * dans celui-ci : en changer décalerait toutes les heures déjà en base.
     */
    private const TIMEZONE = 'Europe/Paris';

    public function boot(): void
    {
        date_default_timezone_set(self::TIMEZONE);

        parent::boot();
    }
}
