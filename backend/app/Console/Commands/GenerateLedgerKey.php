<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Génère la clé secrète du journal de stock et l'écrit dans .env.
 * Équivalent de "php artisan key:generate" pour LEDGER_KEY.
 */
class GenerateLedgerKey extends Command
{
    protected $signature = 'ledger:key
        {--show : Affiche une clé sans modifier le fichier .env}
        {--force : Remplace une clé existante (invalide tous les sceaux existants)}';

    protected $description = 'Génère la clé HMAC du journal de stock (LEDGER_KEY)';

    public function handle(): int
    {
        // 32 octets aléatoires issus du générateur cryptographique du système.
        $key = 'base64:'.base64_encode(random_bytes(32));

        if ($this->option('show')) {
            $this->line($key);

            return self::SUCCESS;
        }

        if (filled(config('kisoa.ledger.key')) && ! $this->option('force')) {
            $this->error('Une clé existe déjà. La remplacer rendrait invalides tous les sceaux du journal.');
            $this->line('Utilisez --force uniquement sur une base vide ou de démonstration.');

            return self::FAILURE;
        }

        $path = $this->laravel->environmentFilePath();
        $content = (string) file_get_contents($path);

        $content = preg_match('/^LEDGER_KEY=.*$/m', $content)
            ? preg_replace('/^LEDGER_KEY=.*$/m', 'LEDGER_KEY='.$key, $content)
            : rtrim($content).PHP_EOL.PHP_EOL.'LEDGER_KEY='.$key.PHP_EOL;

        file_put_contents($path, $content);
        $this->laravel['config']->set('kisoa.ledger.key', $key);

        $this->components->info('Clé du journal de stock générée dans .env.');

        return self::SUCCESS;
    }
}
