<?php

declare(strict_types=1);

namespace MabDJULU\ModuleKit;

/**
 * Registre des modules actifs.
 *
 * Sources : paquets Composer de type « mabdjulu-module » installés dans le
 * projet, et app/Modules.php (zone personnalisable) pour les modules de
 * développement :
 *
 *   return [
 *       'chemins' => ['modules/messagerie'],
 *       'desactiver' => [],
 *   ];
 */
final class Registre
{
    private static ?self $instance = null;

    private static ?string $racineForcee = null;

    private bool $charge = false;

    private ?string $racine = null;

    /** @var array<string, Module> */
    private array $modules = [];

    /** @var list<string> */
    private array $erreurs = [];

    /** @var array<string, list<string>>|null */
    private ?array $cacheDictionnaire = null;

    public static function obtenir(): self
    {
        if (self::$instance === null) {
            $instance = new self();
            $instance->charger();
            self::$instance = $instance;
        }

        return self::$instance;
    }

    /**
     * Réinitialise le registre (tests, nouvelle requête worker).
     * Passer une racine force le dossier projet.
     */
    public static function reinitialiser(?string $racine = null): void
    {
        self::$instance = null;
        self::$racineForcee = $racine;
    }

    public function racine(): ?string
    {
        if ($this->racine !== null) {
            return $this->racine;
        }
        if (self::$racineForcee !== null) {
            return $this->racine = self::$racineForcee;
        }
        $candidat = __DIR__;
        for ($i = 0; $i < 8; $i++) {
            $candidat = dirname($candidat);
            if (is_file($candidat . '/mabika') && is_dir($candidat . '/app')) {
                return $this->racine = $candidat;
            }
        }

        return null;
    }

    private function charger(): void
    {
        if ($this->charge) {
            return;
        }
        $this->charge = true;

        $racine = $this->racine();
        if ($racine === null) {
            return;
        }

        $desactiver = [];
        $chemins = [];

        $fichierConfig = $racine . '/app/Modules.php';
        if (is_file($fichierConfig)) {
            $config = require $fichierConfig;
            if (is_array($config)) {
                foreach ((array) ($config['desactiver'] ?? []) as $nom) {
                    if (is_string($nom) && $nom !== '') {
                        $desactiver[] = strtolower($nom);
                    }
                }
                foreach ((array) ($config['chemins'] ?? []) as $chemin) {
                    if (is_string($chemin) && $chemin !== '') {
                        $chemins[] = str_starts_with($chemin, '/') || preg_match('/^[A-Za-z]:[\\\\\\/]/', $chemin) === 1
                            ? $chemin
                            : $racine . '/' . ltrim($chemin, '/');
                    }
                }
            }
        }

        $installed = $racine . '/vendor/composer/installed.json';
        if (is_file($installed)) {
            $json = json_decode((string) file_get_contents($installed), true);
            $paquets = is_array($json) && isset($json['packages']) && is_array($json['packages'])
                ? $json['packages']
                : (is_array($json) ? $json : []);
            foreach ($paquets as $paquet) {
                if (!is_array($paquet) || ($paquet['type'] ?? '') !== 'mabdjulu-module') {
                    continue;
                }
                $installPath = $paquet['install-path'] ?? null;
                if (!is_string($installPath) || $installPath === '') {
                    continue;
                }
                $chemins[] = $racine . '/vendor/composer/' . $installPath;
            }
        }

        $vus = [];
        foreach ($chemins as $chemin) {
            $reel = realpath($chemin);
            if ($reel === false || isset($vus[$reel])) {
                continue;
            }
            $vus[$reel] = true;
            $this->enregistrerDossier($reel, $desactiver);
        }
    }

    /**
     * @param list<string> $desactiver
     */
    private function enregistrerDossier(string $dossier, array $desactiver = []): void
    {
        try {
            $module = Module::depuisDossier($dossier, self::versionFramework());
        } catch (ErreurModule $e) {
            $this->erreurs[] = $e->getMessage();
            return;
        }
        if (in_array($module->nom, $desactiver, true)) {
            return;
        }
        $this->modules[$module->nom] = $module;
        $this->cacheDictionnaire = null;
    }

    public static function versionFramework(): string
    {
        return defined('MABDJULU_VERSION') ? (string) constant('MABDJULU_VERSION') : '1.3.0';
    }

    /** @return array<string, Module> */
    public function modules(): array
    {
        return $this->modules;
    }

    /** @return list<string> */
    public function erreurs(): array
    {
        return $this->erreurs;
    }

    /**
     * Dictionnaire fusionné des modules actifs (l'application garde priorité).
     *
     * @return array<string, list<string>>
     */
    public function dictionnaire(): array
    {
        if ($this->cacheDictionnaire !== null) {
            return $this->cacheDictionnaire;
        }
        $dictionnaire = [];
        foreach ($this->modules as $module) {
            if ($module->fichierDictionnaire === null) {
                continue;
            }
            try {
                $entrees = Module::lireDictionnaire($module->fichierDictionnaire, $module->nom);
            } catch (ErreurModule $e) {
                $this->erreurs[] = $e->getMessage();
                continue;
            }
            $dictionnaire += $entrees;
        }

        return $this->cacheDictionnaire = $dictionnaire;
    }

    /**
     * Chemin absolu d'une vue de module, ou null.
     * Lien attendu : « messagerie/index » ou « messagerie/index.php ».
     */
    public function resoudreVue(string $lien): ?string
    {
        $lien = ltrim(str_replace('\\', '/', $lien), '/');
        if ($lien === '' || str_contains($lien, '..')) {
            return null;
        }
        $parties = explode('/', $lien);
        $nom = array_shift($parties);
        if ($nom === null || !isset($this->modules[$nom])) {
            return null;
        }
        $base = $this->modules[$nom]->dossierVues;
        if ($base === null) {
            return null;
        }
        $relatif = implode('/', $parties);
        if ($relatif === '') {
            return null;
        }

        $candidats = [];
        if (str_contains($relatif, '.php')) {
            $candidats[] = $relatif;
        } else {
            $candidats[] = $relatif . '_vue.php';
            $candidats[] = $relatif . '.php';
        }

        $baseReelle = realpath($base);
        if ($baseReelle === false) {
            return null;
        }
        foreach ($candidats as $candidat) {
            $reel = realpath($baseReelle . '/' . $candidat);
            if ($reel !== false && is_file($reel) && str_starts_with($reel, $baseReelle . DIRECTORY_SEPARATOR)) {
                return $reel;
            }
        }

        return null;
    }

    /** Classe PHP d'un contrôleur de module, ou null. */
    public function resoudreControleur(string $nom): ?string
    {
        $nom = strtolower(ltrim($nom, '\\'));
        foreach ($this->modules as $module) {
            if (isset($module->controleurs[$nom])) {
                return $module->controleurs[$nom];
            }
        }

        return null;
    }

    /** Module propriétaire d'un contrôleur (nom court), ou null. */
    public function moduleDuControleur(string $nom): ?string
    {
        $nom = strtolower(ltrim($nom, '\\'));
        foreach ($this->modules as $module) {
            if (isset($module->controleurs[$nom])) {
                return $module->nom;
            }
        }

        return null;
    }

    /** Le contrôleur de module accepte-t-il les comptes non administrateurs ? */
    public function accesNonAdmin(string $nom): bool
    {
        $nom = strtolower(ltrim($nom, '\\'));
        foreach ($this->modules as $module) {
            if (isset($module->controleurs[$nom])) {
                return $module->accesNonAdmin;
            }
        }

        return false;
    }

    /**
     * Entrées de menu des modules actifs.
     *
     * @return list<array{module: string, cle: string, route: string, permission: ?string}>
     */
    public function menu(): array
    {
        $menu = [];
        foreach ($this->modules as $module) {
            foreach ($module->menu as $entree) {
                $menu[] = ['module' => $module->nom] + $entree;
            }
        }

        return $menu;
    }

    /** @return list<string> */
    public function permissions(): array
    {
        $permissions = [];
        foreach ($this->modules as $module) {
            foreach ($module->permissions as $permission) {
                $permissions[] = $permission;
            }
        }

        return array_values(array_unique($permissions));
    }

    /**
     * Migrations par module.
     *
     * @return array<string, array{chemin: string, namespace: string}>
     */
    public function migrations(): array
    {
        $migrations = [];
        foreach ($this->modules as $module) {
            if ($module->dossierMigrations !== null) {
                $migrations[$module->nom] = [
                    'chemin' => $module->dossierMigrations,
                    'namespace' => $module->namespaceMigrations,
                ];
            }
        }

        return $migrations;
    }

    /**
     * Feuilles de style déclarées, publiées sous public/assets/modules/{nom}/.
     *
     * @return list<string>
     */
    public function styles(): array
    {
        $styles = [];
        foreach ($this->modules as $module) {
            foreach ($module->styles as $style) {
                $styles[] = 'assets/modules/' . $module->nom . '/' . ltrim($style, '/');
            }
        }

        return $styles;
    }

    /**
     * Scripts déclarés, publiés sous public/assets/modules/{nom}/.
     *
     * @return list<string>
     */
    public function scripts(): array
    {
        $scripts = [];
        foreach ($this->modules as $module) {
            foreach ($module->scripts as $script) {
                $scripts[] = 'assets/modules/' . $module->nom . '/' . ltrim($script, '/');
            }
        }

        return $scripts;
    }

    /**
     * Violations de manifeste ou de dictionnaire des modules actifs.
     *
     * @return list<string>
     */
    public function controler(): array
    {
        $violations = $this->erreurs;
        $controleursVus = [];
        $clesVues = [];
        foreach ($this->modules as $module) {
            foreach ($module->controleurs as $cle => $classe) {
                if (isset($controleursVus[$cle])) {
                    $violations[] = "Contrôleur $cle déclaré par plusieurs modules ({$controleursVus[$cle]} et {$module->nom}).";
                }
                $controleursVus[$cle] = $module->nom;
                if (!str_starts_with($classe, $module->namespace)) {
                    $violations[] = "Contrôleur $classe hors du namespace {$module->namespace}.";
                }
            }
            if ($module->fichierDictionnaire !== null) {
                try {
                    foreach (array_keys(Module::lireDictionnaire($module->fichierDictionnaire, $module->nom)) as $cle) {
                        if (isset($clesVues[$cle])) {
                            $violations[] = "Clé de dictionnaire $cle déclarée par plusieurs modules.";
                        }
                        $clesVues[$cle] = $module->nom;
                    }
                } catch (ErreurModule $e) {
                    $violations[] = $e->getMessage();
                }
            }
        }

        return array_values(array_unique($violations));
    }

    /**
     * Publie les assets d'un module dans public/assets/modules/{nom}/.
     *
     * @return int Nombre de fichiers copiés.
     */
    public function publierAssets(string $nom, ?string $racineApplication = null): int
    {
        $nom = strtolower($nom);
        if (!isset($this->modules[$nom])) {
            throw new ErreurModule("Module inconnu : $nom");
        }
        $module = $this->modules[$nom];
        if ($module->dossierAssets === null) {
            return 0;
        }
        $racine = $racineApplication ?? $this->racine();
        if ($racine === null) {
            throw new ErreurModule("Racine du projet introuvable.");
        }
        $destination = rtrim($racine, '/\\') . '/public/assets/modules/' . $nom;
        if (!is_dir($destination) && !mkdir($destination, 0755, true) && !is_dir($destination)) {
            throw new ErreurModule("Impossible de créer $destination");
        }

        return $this->copierDossier($module->dossierAssets, $destination);
    }

    private function copierDossier(string $source, string $destination): int
    {
        $fichiers = 0;
        $elements = scandir($source);
        if ($elements === false) {
            return 0;
        }
        foreach ($elements as $element) {
            if ($element === '.' || $element === '..') {
                continue;
            }
            $src = $source . '/' . $element;
            $dst = $destination . '/' . $element;
            if (is_dir($src)) {
                if (!is_dir($dst)) {
                    mkdir($dst, 0755, true);
                }
                $fichiers += $this->copierDossier($src, $dst);
            } elseif (is_file($src)) {
                copy($src, $dst);
                $fichiers++;
            }
        }

        return $fichiers;
    }
}
