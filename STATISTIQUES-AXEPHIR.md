# Statistiques AXEPHIR — installation et recette

**Branche de validation : stats-acquisition.** Ne pas déployer sur le site public avant validation.

Le tableau de bord est à `/stats-axephir.php`. Le script de mesure comptabilise uniquement les visites des personnes qui ont accepté la mesure. Aucun identifiant individuel, adresse IP, contenu de formulaire, URL complète, e-mail ou numéro de téléphone n'est transmis dans les événements. Le serveur/hébergeur peut disposer de ses propres journaux techniques.

## Installation OVH

1. Vérifier que l'hébergement exécute PHP 8.1+ et que PDO_SQLITE est disponible (ne pas publier de page phpinfo).
2. Créer sur OVH, **en dehors de tous les répertoires web accessibles**, le dossier `axephir-stats-private` à côté du DocumentRoot. Si nécessaire définir la variable d'environnement `AXEPHIR_STATS_PRIVATE_DIR` sur son chemin absolu. Le processus PHP doit pouvoir lire la configuration et écrire dans ce dossier. Restreindre les droits au compte d'hébergement.
3. Générer localement un mot de passe administrateur aléatoire et long, puis son hash avec `password_hash(..., PASSWORD_DEFAULT)` en PHP. Placer uniquement le hash dans le fichier privé `config.php` :

   ```php
   <?php
   return ['password_hash' => 'REMPLACER_PAR_LE_HASH_GENERE'];
   ```

   Ne jamais enregistrer ce fichier, le mot de passe ou la base SQLite dans GitHub. Le code refuse une configuration située dans le DocumentRoot, mais il faut aussi vérifier que le dossier n'est exposé par aucun autre domaine ou alias.
4. Mettre les fichiers de la branche dans un environnement de recette HTTPS, puis configurer `SITE_ORIGIN` dans le PHP et l'origine dans le JS pour cet environnement. Sur le domaine final, aucun changement de ces deux valeurs n'est requis.
5. Le dashboard est accessible uniquement après authentification. La collecte est indépendante du formulaire Firebase déjà présent, dont le fonctionnement reste inchangé. Les statistiques sont initialement vides. Pas de reconstitution de l'historique.

## Recette obligatoire

- Vérifier que le tableau privé exige le mot de passe, que le fichier SQLite et la configuration sont inaccessibles via HTTP, et que la déconnexion fonctionne.
- Accepter la mesure sur une page, ouvrir les autres pages, effectuer un clic email / WhatsApp / SaaS. Vérifier les compteurs. Vérifier qu'un refus ou retrait du choix empêche les nouveaux événements, sans empêcher de naviguer.
- Tester la confirmation réelle d'une demande de projet via Firebase : seul le succès du formulaire doit augmenter « Demandes envoyées ».
- Activer le mode test depuis le dashboard, puis naviguer : les événements doivent être séparés des compteurs publics. Refaire sur chaque appareil utilisé pour tester; désactiver avec le bouton prévu.
- Tester les liens `?utm_source=chatgpt`, `?utm_source=instagram`, `?utm_source=google`, `?utm_source=email`. Sans référent connu, le trafic est classé direct. Des outils bloquent ou suppriment parfois le référent; la mesure n'est pas exhaustive.
- Vérifier que l'endpoint refuse les requêtes mal formées ou cross-origin. Un endpoint de comptage public ne garantit pas l'absence de trafic automatisé ou frauduleux; surveiller la volumétrie.
- Vérifier la révision de la politique de confidentialité et les modalités d'information avant mise en production.

## Données

Agrégats par date (Europe/Paris), page, source, type d'événement et mode test; conservation glissante de 13 mois (nettoyage lors de la collecte). Pas de compte de visiteurs uniques, pas d'identification des prospects, pas d'import automatique des statistiques ChatGPT Business Hub ou Search Console. Les formulaires confirmés sont comptés après retour positif de Firebase; les clics ne sont pas assimilés à des ventes. Les statistiques de collecte ne remplacent pas les comptes de vente et les données de prospection.
