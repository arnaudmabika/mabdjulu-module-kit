<?php

declare(strict_types=1);

namespace MabDJULU\ModuleKit;

/**
 * Commandes `php mabika module:*` (list, check, install, update, remove).
 *
 * Les commandes sont explicites : aucun plugin Composer n'exécute de code à
 * l'installation du paquet.
 */
final class CliModules
{
    public function __construct(private ?string $racine = null)
    {
    }

    /**
     * @param list<string> $arguments
     */
    public function executer(string $sousCommande, array $arguments): int
    {
        return match ($sousCommande) {
            '', 'help' => $this->aide(),
            'list' => $this->liste(),
            'check' => $this->verifier(),
            'install', 'update' => $this->installer($arguments[0] ?? ''),
            'remove' => $this->retirer($arguments[0] ?? ''),
            'search' => $this->rechercher($arguments[0] ?? ''),
            default => $this->inconnue($sousCommande),
        };
    }

    private function aide(): int
    {
        echo "Modules MabDJULU 1.3 (kit v2) :\n";
        echo "  php mabika module:list              Lister les modules actifs\n";
        echo "  php mabika module:check             Vérifier manifestes et dictionnaires\n";
        echo "  php mabika module:install {nom}     Publier les assets dans public/assets/modules/{nom}\n";
        echo "  php mabika module:update {nom}      Republier les assets\n";
        echo "  php mabika module:migrate [nom]     Appliquer les migrations des modules\n";
        echo "  php mabika module:remove {nom}      Retirer les assets publiés\n";
        echo "  php mabika module:search [terme]  Chercher des modules sur Packagist
";

        return 0;
    }

    private function liste(): int
    {
        $registre = $this->registre();
        $modules = $registre->modules();
        if ($modules === []) {
            echo "Aucun module actif.\n";
            echo "Installez un paquet « mabdjulu-module » ou ajoutez son chemin dans app/Modules.php.\n";
            return 0;
        }
        foreach ($modules as $module) {
            echo sprintf("• %s %s — %s (MabDJULU %s)\n", $module->nom, $module->version, $module->dossier, $module->frameworkRequis);
        }

        return 0;
    }

    private function verifier(): int
    {
        $registre = $this->registre();
        $violations = $registre->controler();
        if ($violations === []) {
            $total = count($registre->modules());
            echo "✓ Modules valides ($total actif(s)).\n";
            return 0;
        }
        foreach ($violations as $violation) {
            echo "✗ $violation\n";
        }

        return 1;
    }

    private function installer(string $nom): int
    {
        $nom = strtolower(trim($nom));
        if ($nom === '') {
            echo "Usage : php mabika module:install {nom}\n";
            return 1;
        }
        $registre = $this->registre();
        try {
            $fichiers = $registre->publierAssets($nom, $this->racine ?? $registre->racine());
        } catch (ErreurModule $e) {
            echo "✗ " . $e->getMessage() . "\n";
            return 1;
        }
        echo "✓ Module $nom : $fichiers fichier(s) publié(s) dans public/assets/modules/$nom\n";
        echo "Étapes suivantes : php mabika module:check puis php mabika module:migrate $nom\n";

        return 0;
    }

    private function rechercher(string $terme): int
    {
        $terme = trim($terme);
        $url = 'https://packagist.org/search.json?type=mabdjulu-module' . ($terme !== '' ? '&q=' . urlencode($terme) : '');
        $contenu = @file_get_contents($url);
        if ($contenu === false) {
            echo "Impossible de contacter Packagist.\n";
            return 1;
        }
        $data = json_decode($contenu, true);
        $paquets = is_array($data['results'] ?? null) ? $data['results'] : [];
        if ($paquets === []) {
            echo "Aucun module trouve.\n";
            return 0;
        }
        foreach ($paquets as $p) {
            echo sprintf("- %s - %s\n", $p['name'] ?? '?', $p['description'] ?? '');
        }
        echo count($paquets) . " module(s).\n";
        return 0;
    }
    private function retirer(string $nom): int
    {
        $nom = strtolower(trim($nom));
        if ($nom === '' || preg_match('/^[a-z][a-z0-9-]*$/', $nom) !== 1) {
            echo "Usage : php mabika module:remove {nom}\n";
            return 1;
        }
        $racine = $this->racine ?? $this->registre()->racine();
        if ($racine === null) {
            echo "✗ Racine du projet introuvable.\n";
            return 1;
        }
        $dossier = rtrim($racine, '/\\') . '/public/assets/modules/' . $nom;
        if (!is_dir($dossier)) {
            echo "ℹ Aucun asset publié pour $nom.\n";
        } else {
            $this->supprimerDossier($dossier);
            echo "✓ Assets publiés de $nom supprimés.\n";
        }
        echo "Pour désinstaller le paquet : composer remove mabdjulu/$nom\n";

        return 0;
    }

    private function supprimerDossier(string $dossier): void
    {
        $elements = scandir($dossier);
        if ($elements === false) {
            return;
        }
        foreach ($elements as $element) {
            if ($element === '.' || $element === '..') {
                continue;
            }
            $chemin = $dossier . '/' . $element;
            if (is_dir($chemin)) {
                $this->supprimerDossier($chemin);
            } else {
                unlink($chemin);
            }
        }
        rmdir($dossier);
    }

    private function inconnue(string $sousCommande): int
    {
        echo "✗ Sous-commande module inconnue : $sousCommande\n";
        $this->aide();

        return 1;
    }

    private function registre(): Registre
    {
        if ($this->racine !== null) {
            Registre::reinitialiser($this->racine);
        }

        return Registre::obtenir();
    }
}
