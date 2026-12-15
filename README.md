# Rétro Sapin

## Essai local

Avec PHP 8.4, depuis la racine du projet, lance `php -S 127.0.0.1:8080 -t public` et ouvre http://127.0.0.1:8080. Le parent de public doit permettre la création de data. Avec Docker, utilise ces commandes.

```sh
docker build -t retro-sapin .
docker run --rm -p 127.0.0.1:8080:80 -v sapin_local:/var/www/data retro-sapin
```

Le mot de passe provisoire est la constante ADMIN_PASSWORD de public/api.php. Garde le dépôt et l’image privés tant que ce secret est intégré. Change-le avant ouverture au public. La création de session ne limite pas les tentatives de connexion.

## Animer une rétro

1. Dans Admin, saisis le mot de passe et crée une session. Clique sur le code en haut pour copier le lien. Conserve-le pour retrouver ton atelier.
2. Les participants ouvrent le lien ou saisissent le code dans Participer. Toute personne ayant le code peut lire, modifier, supprimer ou exporter les décorations de cette session.
3. Choisis une décoration et ajoute un message facultatif. Déplace la décoration en la faisant glisser. Un clic ouvre le texte complet. Le sapin reste fixe.
4. Pour une guirlande, utilise les poignées de largeur, hauteur et rotation. Si elles sont cachées, clique sur la guirlande puis ferme la fenêtre. Zoome pour faciliter les manipulations tactiles.
5. Glisse le fond pour naviguer, utilise la molette, deux doigts ou les commandes de zoom. Le bouton de cadrage recentre le sapin.
6. Enregistrer télécharge le JSON de la session active, code compris. Garde ce fichier confidentiel. Le serveur enregistre déjà chaque changement, au relâchement pour un déplacement. Il n’y a pas de fonction de réimport dans l’interface.

## GitHub et GHCR

Dépose le contenu de ce dossier à la racine d’un dépôt GitHub en incluant .github/workflows/docker.yml. Un push sur main ou un lancement manuel dans Actions publie ghcr.io/PROPRIETAIRE/retro-sapin avec les tags latest et SHA du commit pour amd64 et arm64. Le workflow utilise GITHUB_TOKEN et nécessite le droit packages:write.

## EC2, Docker Compose et Caddy sur l’hôte

Fais pointer le DNS A de retro-sapin.agiletoolkit.fr vers l’IPv4 publique stable de ton EC2. Les ports 80 et 443 doivent être accessibles à Caddy. Le port 8097 reste local. Place compose.yml dans un dossier dédié et exécute ces commandes dans ce dossier. Remplace mon-compte par le propriétaire GitHub en minuscules.

```sh
echo 'GHCR_OWNER=mon-compte' > .env
# Si le package est privé, utilise un jeton de lecture read:packages à l’invite.
docker login ghcr.io -u mon-compte
docker compose config
docker compose pull
docker compose up -d
curl -I http://127.0.0.1:8097/
```

Ajoute le contenu de Caddyfile.fragment au Caddyfile existant en dehors des autres blocs. Si tu utilises le service systemd avec son chemin par défaut, valide et recharge la configuration.

```sh
sudo caddy validate --config /etc/caddy/Caddyfile
sudo systemctl reload caddy
```

Ouvre https://retro-sapin.agiletoolkit.fr. Pour mettre à jour l’application, relance docker compose pull puis docker compose up -d. Si Caddy tourne dans Docker, relie les deux services au même réseau Docker et utilise retro-sapin:80 comme cible à la place de 127.0.0.1:8097.

## Stockage et limites

Une instance PHP, un volume local et un seul fichier de données /var/www/data/boards.json hors du répertoire web. Un verrou .lock protège les accès concurrents et un fichier temporaire sert au remplacement atomique. Le serveur vérifie les conflits de texte. Pour deux déplacements simultanés du même objet, le dernier enregistré gagne.

Le navigateur interroge le serveur chaque seconde au premier plan et toutes les quatre secondes en arrière-plan, sous réserve des limites du navigateur. Les requêtes sans changement renvoient HTTP 204. Le serveur lit l’ensemble des sessions à chaque requête. Ce choix convient à de petits ateliers. Aucune expiration automatique. Évite de laisser les sessions s’accumuler indéfiniment.

Après création d’une session, sauvegarde toutes les sessions depuis le dossier Compose avec la commande suivante. Ne supprime pas le volume avec docker compose down -v.

```sh
docker compose cp retro-sapin:/var/www/data/boards.json "sapins-$(date +%F-%H%M%S).json"
```

## Vérifier l’API

Avec Python 3 et PHP en ligne de commande, lance le test depuis la racine avec le port 18746 libre. Il utilise un répertoire temporaire indépendant.

```bash
read -rs -p 'Mot de passe admin : ' ADMIN_TEST_PASSWORD
export ADMIN_TEST_PASSWORD
python3 tests/check.py
unset ADMIN_TEST_PASSWORD
```
