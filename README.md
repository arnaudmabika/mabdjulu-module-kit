# mabdjulu/module-kit v2

Kit de modules pour **MabDJULU 1.3**.

- Manifeste dans `composer.json` : `extra.mabdjulu.module`.
- Registre des modules actifs : `MabDJULU\ModuleKit\Registre`.
- Commandes : `php mabika module:list`, `module:check`, `module:install`,
  `module:update`, `module:migrate`, `module:remove`.
- Dictionnaires de modules : format `'cle' => [FR, EN]`, préfixés par le nom du
  module (`messagerie_...`), chargés par `laLang()`.
- Vues : `vue('nom/chemin')` cherche dans `app/Views/` puis dans le module.
- Assets publiés dans `public/assets/modules/{nom}/`.
- CSS (Bootstrap 5, CSS), HTMX, aucun build JavaScript.

Guide complet : `docs/MODULES.md` et `docs/en/MODULES.md` du framework.
