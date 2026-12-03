# Changelog plugin Oklyn

>**IMPORTANT**
>
>Pour rappel s'il n'y a pas d'information sur la mise à jour, c'est que celle-ci concerne uniquement de la mise à jour de documentation, de traduction ou de texte.

# 03/12/2026
- Nouveau widget (PC et mobile) : filtration (état, mode, boutons Auto / Marche / Arrêt), températures de l'eau et de l'air, pH, redox et sel colorés selon l'**état donné par Oklyn**, auxiliaires avec leur nom de l'application Oklyn
- Nouvelles commandes **État Ph**, **État Orp**, **État Sel** (Normal, Attention, Danger), utilisables dans les scénarios, et **Connecté**
- Correction : la commande **Pompe status** était supprimée puis recréée à chaque mise à jour du plugin, ce qui effaçait son historique
- Correction : la date de mesure était affichée en heure UTC au lieu de l'heure locale
- Une API Oklyn injoignable ne remplace plus les valeurs par du vide ; un ordre refusé par Oklyn (pompe ou auxiliaire) est signalé en erreur
- Moins d'appels à l'API Oklyn : 2 à 3 par minute au lieu de 4, et seules les mesures du pack choisi sont lues (environ 2 000 appels par jour au lieu de 6 300)
- La clé API est chiffrée dans la base Jeedom et masquée dans la configuration
- Les commandes renommées gardent leur nom ; les commandes des auxiliaires ne sont créées que si l'auxiliaire est utilisé

# 13/08/2024
- Version **4.4** minimum
- Mise en place du **Full JS**
- Utilisation de la classe **http** de **Jeedom**

# 08/08/2023
- Rajout d'un cron de 1 min pour les pompes et auxilaires

# 28/08/2022
- Mise en place d'un widget dashbord sans sel et auxilaire 2

# 15/08/2022
- Mise en place du design sur le dashbord comme l'app mobile de Oklyn
- Supression des doublons de statut
- Mise en place des historiques sur le dashbord sur un clique pour toutes les informations
- Mise en place d'un panel qui regroupe toutes les historiques des informations

# 07/05/2022
- Optimisation du design coté desktop et vue mobile

# 01/05/2022
- Fix Bug : si la personne n'avez pas le sel ou autre et qu'il avait activé le pack, il y avait un soucis sur le dashbord merci à **bart40140**

# 29/04/2022
- Optimisation du design coté desktop et vue mobile

# 15/03/2021
- Mise en place du sel
- Mise en place de l'auxilaire 2

# 28/12/2021
- Mise en place du graphe pour la 4.2 sur la tuile
- Optimisation du code JS en Vanilla
- Mise en place des generics pour la 4.2

# 18/06/2021
- Mise en place du plugin
