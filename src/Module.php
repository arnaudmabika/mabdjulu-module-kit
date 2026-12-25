<?php

declare(strict_types=1);

namespace MabDJULU\ModuleKit;

/**
 * Module MabDJULU déclaré dans le composer.json de son paquet.
 *
 * Le manifeste vit dans extra.mabdjulu.module. Les chemins sont relatifs au
 * dossier du paquet. Aucun chemin ne peut sortir du paquet.
 */
final class Module
{
    /**
     * @param array<string, string>                                $controleurs
     * @param list<array{cle: string, route: string, permission: ?string}> $menu
     * @param list<string>                                         $permissions
     * @param list<string>                                         $styles
     * @param list<string>                                         $scripts
     */
    private function __construct(
        public readonly string $nom,
        public readonly string $version,
        public readonly string $dossier,
        public readonly string $frameworkRequis,
        public readonly string $namespace,
        public readonly array $controleurs,
        public readonly ?string $dossierVues,
        public readonly ?string $fichierDictionnaire,
        public readonly ?string $dossierMigrations,
        public readonly string $namespaceMigrations,
        public readonly ?string $dossierAssets,
        public readonly array $menu,
        public readonly array $permissions,
        public readonly array $styles,
        public readonly array $scripts,
        public readonly bool $accesNonAdmin,
    ) {
    }

    public static function depuisDossier(string $dossier, string $versionFramework = ''): self
    {
        $reel = realpath($dossier);
        if ($reel === false || !is_dir($reel)) {
            throw new ErreurModule("Dossier de module introuvable : $dossier");
        }

        $fichier = $reel . '/composer.json';
        if (!is_file($fichier)) {
            throw new ErreurModule("composer.json introuvable dans $reel");
        }

        $composer = json_decode((string) file_get_contents($fichier), true);
        if (!is_array($composer)) {
            throw new ErreurModule("composer.json illisible dans $reel");
        }

        $manifeste = $composer['extra']['mabdjulu']['module'] ?? null;
        if (!is_array($manifeste)) {
            throw new ErreurModule("Manifeste extra.mabdjulu.module manquant dans $reel");
        }

        $nom = strtolower((string) ($manifeste['nom'] ?? ''));
        if (preg_match('/^[a-z][a-z0-9-]*$/', $nom) !== 1) {
            throw new ErreurModule("Nom de module invalide dans $reel (attendu : a-z, 0-9, tirets).");
        }

        $version = (string) ($composer['version'] ?? $manifeste['version'] ?? '');
        if (preg_match('/^\d+\.\d+\.\d+$/', $version) !== 1) {
            throw new ErreurModule("Version du module $nom invalide (attendu : x.y.z).");
        }

        $contrainte = (string) ($manifeste['framework'] ?? '');
        if ($contrainte === '') {
            throw new ErreurModule("Contrainte de framework manquante pour le module $nom.");
        }
        self::verifierContrainte($contrainte);
        if ($versionFramework !== '' && !self::compatible($contrainte, $versionFramework)) {
            throw new ErreurModule(
                "Le module $nom exige MabDJULU $contrainte, version installée : $versionFramework."
            );
        }

        $namespace = rtrim((string) ($manifeste['namespace'] ?? ''), '\\') . '\\';
        if ((string) ($manifeste['namespace'] ?? '') === '') {
            throw new ErreurModule("Namespace manquant pour le module $nom.");
        }

        $controleurs = [];
        $brutControleurs = $manifeste['controleurs'] ?? [];
        if (is_array($brutControleurs)) {
            foreach ($brutControleurs as $cle => $classe) {
                $cle = strtolower((string) $cle);
                if (preg_match('/^[a-z][a-z0-9_-]*$/', $cle) !== 1 || !is_string($classe) || $classe === '') {
                    throw new ErreurModule("Contrôleur invalide pour le module $nom.");
                }
                $controleurs[$cle] = ltrim($classe, '\\');
            }
        }

        $dossierVues = self::chemin($reel, $manifeste['vues'] ?? null, true, $nom, 'vues');
        $fichierDictionnaire = self::chemin($reel, $manifeste['dictionnaire'] ?? null, false, $nom, 'dictionnaire');
        $dossierMigrations = self::chemin($reel, $manifeste['migrations'] ?? null, true, $nom, 'migrations');
        $dossierAssets = self::chemin($reel, $manifeste['assets'] ?? null, true, $nom, 'assets');

        $dictionnaire = $fichierDictionnaire !== null
            ? self::lireDictionnaire($fichierDictionnaire, $nom)
            : [];

        $menu = [];
        $brutMenu = $manifeste['menu'] ?? [];
        if (is_array($brutMenu)) {
            foreach ($brutMenu as $entree) {
                if (!is_array($entree)) {
                    throw new ErreurModule("Entrée de menu invalide pour le module $nom.");
                }
                $cleMenu = (string) ($entree['cle'] ?? '');
                $route = ltrim((string) ($entree['route'] ?? ''), '/');
                $permission = isset($entree['permission']) ? (string) $entree['permission'] : null;
                if ($cleMenu === '' || preg_match('#^[a-z0-9_-]+/[a-z0-9_-]+$#', $route) !== 1) {
                    throw new ErreurModule("Entrée de menu invalide pour le module $nom (clé et route attendues).");
                }
                if (!isset($dictionnaire[strtolower($cleMenu)])) {
                    throw new ErreurModule("Clé de menu $cleMenu absente du dictionnaire du module $nom.");
                }
                $menu[] = ['cle' => $cleMenu, 'route' => $route, 'permission' => $permission];
            }
        }

        $permissions = [];
        foreach ((array) ($manifeste['permissions'] ?? []) as $permission) {
            if (is_string($permission) && $permission !== '') {
                $permissions[] = $permission;
            }
        }

        $styles = self::listeChemins((array) ($manifeste['styles'] ?? []));
        $scripts = self::listeChemins((array) ($manifeste['scripts'] ?? []));

        return new self(
            nom: $nom,
            version: $version,
            dossier: $reel,
            frameworkRequis: $contrainte,
            namespace: $namespace,
            controleurs: $controleurs,
            dossierVues: $dossierVues,
            fichierDictionnaire: $fichierDictionnaire,
            dossierMigrations: $dossierMigrations,
            namespaceMigrations: $namespace . 'Migrations',
            dossierAssets: $dossierAssets,
            menu: $menu,
            permissions: $permissions,
            styles: $styles,
            scripts: $scripts,
            accesNonAdmin: (bool) ($manifeste['acces_non_admin'] ?? false),
        );
    }

    /**
     * Dictionnaire du module : format MabDJULU 'cle' => [FR, EN].
     *
     * @return array<string, list<string>>
     */
    public static function lireDictionnaire(string $fichier, string $nom): array
    {
        $entrees = require $fichier;
        if (!is_array($entrees)) {
            throw new ErreurModule("Le dictionnaire du module $nom doit retourner un tableau.");
        }

        $propre = [];
        foreach ($entrees as $cle => $traductions) {
            $cle = strtolower((string) $cle);
            if (!str_starts_with($cle, $nom . '_')) {
                throw new ErreurModule("Clé de dictionnaire $cle invalide : préfixe {$nom}_ attendu.");
            }
            if (!is_array($traductions) || !isset($traductions[0], $traductions[1])) {
                throw new ErreurModule("Traduction incomplète pour $cle : FR et EN sont obligatoires.");
            }
            $fr = trim((string) $traductions[0]);
            $en = trim((string) $traductions[1]);
            if ($fr === '' || $en === '') {
                throw new ErreurModule("Traduction vide pour $cle : FR et EN sont obligatoires.");
            }
            /** @var list<string> $liste */
            $liste = array_values(array_map(static fn (mixed $v): string => (string) $v, $traductions));
            $propre[$cle] = $liste;
        }

        return $propre;
    }

    /**
     * Version du framework compatible avec la contrainte du module.
     */
    public static function compatible(string $contrainte, string $version): bool
    {
        $contrainte = trim($contrainte);
        if (preg_match('/^\^(\d+)(?:\.(\d+))?(?:\.(\d+))?$/', $contrainte, $m) === 1) {
            $maj = (int) $m[1];
            $min = (int) ($m[2] ?? 0);
            $cor = (int) ($m[3] ?? 0);
            $versionMaj = (int) explode('.', $version)[0];
            if ($versionMaj !== $maj) {
                return false;
            }
            return version_compare($version, "$maj.$min.$cor", '>=');
        }
        if (preg_match('/^>=(\d+)(?:\.(\d+))?(?:\.(\d+))?$/', $contrainte, $m) === 1) {
            return version_compare($version, ((int) $m[1]) . '.' . ((int) ($m[2] ?? 0)) . '.' . ((int) ($m[3] ?? 0)), '>=');
        }
        if (preg_match('/^(\d+)\.(\d+)\.\*$/', $contrainte, $m) === 1) {
            $parties = explode('.', $version);
            return (int) $parties[0] === (int) $m[1] && (int) $parties[1] === (int) $m[2];
        }

        throw new ErreurModule("Contrainte de framework non prise en charge : $contrainte");
    }

    private static function verifierContrainte(string $contrainte): void
    {
        self::compatible($contrainte, '999.0.0');
    }

    private static function chemin(string $dossier, mixed $relatif, bool $estDossier, string $nom, string $champ): ?string
    {
        if (!is_string($relatif) || trim($relatif) === '') {
            return null;
        }
        $cible = realpath($dossier . '/' . ltrim($relatif, '/'));
        $base = realpath($dossier);
        if ($cible === false || $base === false || !str_starts_with($cible, $base . DIRECTORY_SEPARATOR)) {
            throw new ErreurModule("Chemin $champ invalide pour le module $nom.");
        }
        if ($estDossier && !is_dir($cible)) {
            throw new ErreurModule("Dossier $champ introuvable pour le module $nom : $relatif");
        }
        if (!$estDossier && !is_file($cible)) {
            throw new ErreurModule("Fichier $champ introuvable pour le module $nom : $relatif");
        }

        return $cible;
    }

    /**
     * @param array<mixed> $valeurs
     * @return list<string>
     */
    private static function listeChemins(array $valeurs): array
    {
        $liste = [];
        foreach ($valeurs as $valeur) {
            if (is_string($valeur) && trim($valeur) !== '') {
                $liste[] = ltrim($valeur, '/');
            }
        }

        return $liste;
    }
}
