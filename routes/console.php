<?php

use Illuminate\Support\Facades\Schedule;

// Alertes de maintenance préventive (règles A-01 à A-03), chaque matin.
Schedule::command('medica:alerts')->dailyAt('08:00')->withoutOverlapping();

// Sauvegarde de la base, chaque nuit.
Schedule::command('medica:backup')->dailyAt('03:00')->withoutOverlapping();
