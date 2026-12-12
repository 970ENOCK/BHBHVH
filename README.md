# AeroMind OS

Prototype PHP/MariaDB local pour visualiser et générer des données de vol fictives. Il ne communique pas avec un avion, un simulateur certifié ou un système de contrôle.

## Utilisation

1. Demarrer Apache et MySQL depuis XAMPP.
2. Ouvrir `https://localhost/phpmyadmin`.
3. La base `aeromind_os` et ses tables sont déjà créées directement dans MariaDB.
4. Ouvrir `https://localhost/aeromind-os/setup.php` et créer le premier administrateur. Cette page ne fonctionne que s’il n’existe pas encore d’administrateur actif.
5. Se connecter via `https://localhost/aeromind-os/login.php`.
6. Choisir un scénario puis sélectionner **Démarrer le flux**. Le simulateur crée un scénario et enregistre une mesure fictive toutes les deux secondes; sélectionner **Arrêter le flux** pour terminer.

Tables creees :

- `aircraft` : aeronefs fictifs de demonstration.
- `simulation_runs` : scenarios de simulation rattaches a un aeronef.
- `telemetry_samples` : mesures fictives par scenario.
- `maintenance_events` : historique de maintenance de demonstration.
- `system_alerts` : alertes de demonstration.
- `app_users` : comptes et rôles (`admin`, `operator`, `viewer`).
- `auth_login_attempts` : limitation des tentatives de connexion.
- `audit_events` : journal des événements d’authentification et de simulation.

La connexion PHP par défaut vise un XAMPP local (`localhost`, utilisateur `root`, mot de passe vide). Si votre compte MySQL local utilise un mot de passe, configurez `AEROMIND_DB_HOST`, `AEROMIND_DB_NAME`, `AEROMIND_DB_USER` et `AEROMIND_DB_PASSWORD` dans l'environnement PHP. Ne pas exposer cette configuration à Internet.

## Structure du projet

- `index.php` : tableau de bord et historique.
- `simulate.php` : génération transactionnelle de mesures synthétiques avec protection CSRF.
- `api/simulation.php` : API locale pour démarrer, faire avancer et arrêter le flux synthétique.
- `setup.php`, `login.php`, `logout.php`, `users.php` : première configuration, authentification, déconnexion et gestion des comptes.
- `database.php` : connexion PDO à MariaDB.
- `includes/bootstrap.php` : session sécurisée, en-têtes HTTP et jeton CSRF.
- `includes/auth_schema.php` et `includes/auth_helpers.php` : schéma local, rôles et audit.
- `assets/css/style.css` : interface responsive.
- `assets/js/live-simulation.js` : contrôle du flux et mise à jour des mesures dans le navigateur.

## Comptes et API

- **Administrateur** : accès au tableau de bord et création de comptes opérateur/consultation.
- **Opérateur** : lancer et arrêter des scénarios synthétiques.
- **Consultation** : voir les indicateurs et l’historique sans lancer de simulation.
- `POST api/simulation.php` : actions `start`, `tick`, `stop`; session authentifiée, rôle opérateur/admin et jeton CSRF requis. Limites de cadence appliquées côté serveur.
- Les mots de passe sont stockés avec `password_hash`; la connexion est limitée après cinq échecs pendant 15 minutes.

Les protections applicatives comprennent des requêtes SQL préparées, échappement HTML, jetons CSRF, sessions `HttpOnly`/`SameSite`, rotation d’identifiant à la connexion, expiration après 30 minutes d’inactivité, en-têtes CSP, protection contre l’intégration en iframe et journalisation d’audit. Ce sont des protections utiles pour le prototype, pas une garantie qu’un système soit inviolable.

Le schéma de communication et les trois zones réseau affichés sur le tableau de bord sont conceptuels. Ils ne configurent aucun routeur, pare-feu, tunnel, liaison satellite ou système embarqué.

La section de prototype au sol présente des pistes de maquette (Raspberry Pi/nftables, ESP32 à valeurs synthétiques, liaison 4G/WireGuard et tableau de bord). Elles ne sont pas connectées entre elles dans cette application. WireGuard chiffre un tunnel mais ne le rend pas unidirectionnel; le tableau de bord ne reçoit actuellement aucune télémétrie matérielle en direct.

## Limites de sécurité

Ce prototype ne fournit et ne doit pas servir de connexion directe à un avion ni à ses systèmes de commande. Il n’est ni certifié pour l’aviation, ni évalué par un audit de sécurité professionnel. Les interfaces avioniques et systèmes de contrôle sont des environnements critiques certifiés; tout projet réel doit passer par le constructeur, l’exploitant et des ingénieurs avioniques/certification, dans un banc d’essai autorisé et isolé. Ne pas exposer cette installation XAMPP à Internet.
