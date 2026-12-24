# Logique de travail

## Conventions du projet
- Aucune valeur métier en dur : tout se paramètre dans l'admin (`SettingsSchema`).
- SweetAlert2 pour toutes les notifications et confirmations (jamais `alert()` / `confirm()`).
- Tableaux CRUD simples en modale (modèle : `resources/views/admin/coupons/index.blade.php`, attribut `data-crud`).
- Mobile d'abord : vérifier à 375×812.
- Lire `CLAUDE.md` (règles Laravel Boost) : Pint avant de finir, tests ciblés, pas de nouvelle dépendance sans accord, pas de documentation créée sans demande.

## Commandes
- Dans l'environnement Claude, `php` n'est **pas** dans le PATH de Bash : utiliser PowerShell.
  - Tests : `php artisan test --compact` (suite complète : environ 8 minutes, à lancer en arrière-plan) ; un fichier : `php artisan test --compact tests/Feature/ChatBotTest.php`.
  - Style : `vendor\bin\pint --dirty --format agent`.
- Base de développement MySQL (root, mot de passe défini dans `.env`) ; tests en SQLite mémoire.
- Si un changement front ne s'affiche pas : `npm run build` ou `npm run dev`.

## Autorisations
- Ne **jamais supprimer d'utilisateurs** (les comptes en ligne sont à conserver).
- Commit, push, pull request, fusion et déploiement : **demander l'accord à chaque fois**.
- Suppression définitive : annoncer d'abord ce qui sera supprimé.
- Connexions (cPanel, admin en ligne, Facebook) : c'est l'utilisateur qui saisit les identifiants.

## Déploiement (méthode actuelle)
1. En local : tests ciblés, Pint, commit et push.
2. Archive zip des fichiers modifiés : `git archive --format=zip -o <archive>.zip HEAD <fichiers>`.
3. Envoi par le gestionnaire de fichiers cPanel dans `~/deploy-mk/`, puis sauvegarde des fichiers qui vont être remplacés.
4. Terminal cPanel : `unzip -oq <archive>.zip -d ~/makerade`, puis avec `/opt/alt/php84/usr/bin/php artisan` : `optimize:clear`, `config:cache`, `migrate --force`, `route:cache`, `view:cache`, `cache:clear`.
5. Contrôler en ligne (accueil, boutique, panier, pages admin touchées) et le journal des erreurs.

Les fichiers du serveur sont écrasés par les archives : le clone Git qui s'y trouve n'est plus la référence. Ne pas y lancer `git pull` sans avoir d'abord contrôlé `git status`. Détails et pièges : `DOCUMENTATION_TECHNIQUE.md` §9.

## GitHub
- `gh` n'est pas connecté sur ce PC : les pull requests s'ouvrent et se fusionnent dans le navigateur.

## Pièges rencontrés
- Terminal cPanel : commandes en ASCII seulement (les accents se perdent) et pas de `!` entre guillemets doubles.
- PowerShell 5.1 : ne pas réécrire un fichier avec `Get-Content -Raw` puis `Set-Content` (les accents sont abîmés).
- Sous Windows, `php artisan test --filter='A|B'` échoue (le `|` est interprété) : passer un fichier de test.
- Dans Bash, les heredocs contenant des guillemets mixtes plantent parfois : écrire un script Python dans le dossier temporaire de session et l'exécuter.
- Fichiers en CRLF : les scripts de patch doivent conserver les fins de ligne (Git avertit « CRLF will be replaced », sans conséquence).
- Les migrations doivent rester portables SQLite/MySQL (pas de `UPDATE … JOIN`).
- Les réponses JSON échappent les accents : comparer sur `json('reply')` plutôt que sur le texte brut.
- Se connecter dans le navigateur de test : si `form.submit()` n'aboutit pas, poster via `fetch` puis recharger.
- Compte admin de test : `admin@makerade.test` / `password`. Nettoyer les données de test créées dans la base de développement.
