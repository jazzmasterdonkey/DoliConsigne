# DoliConsigne

*[English version](README.md)*

Consigne sur les bouteilles de vin pour l'ERP/CRM [Dolibarr](https://www.dolibarr.org).

Chaque produit reçoit un montant de consigne. DoliConsigne ajoute et tient à jour les lignes de consigne sur les commandes et factures clients en brouillon, permet de rembourser la consigne quand les bouteilles reviennent et affiche le solde de consigne de chaque client.

## Fonctionnalités

- **Catégories de consigne** (dictionnaire *Configuration > Dictionnaires > Catégories de consigne*) : un code, un libellé et un montant par bouteille (par exemple « Bouteille 75 cl » 0.50, « Magnum » 2.00). Chaque produit reçoit sa catégorie dans le champ « Catégorie de consigne » de sa fiche (montant hors taxe). Le montant se change à un seul endroit.
- **Lignes de consigne automatiques** sur les commandes et factures clients en brouillon : une ligne par catégorie (« Bouteille 75 cl », quantité = bouteilles concernées). Les lignes suivent chaque ajout, modification et suppression de produit et restent en bas du document. Un avoir rembourse la consigne avec la marchandise.
- **TVA configurable** : hors TVA (dépôt de garantie, par défaut) ou avec TVA à un taux configurable.
- **Par client** : une case « Gestion de la consigne » sur le tiers (attribut supplémentaire, cochée par défaut à la création). Les clients sans cette case n'ont ni ligne de consigne, ni zone sur le bon de livraison, ni déduction de retour. Un bouton de la configuration l'active pour les clients existants.
- **Zone sur le bon de livraison** : quand des bouteilles consignées sont livrées, un cadre est ajouté en bas du PDF : une ligne par catégorie (quantité livrée x montant unitaire), une case où le livreur note les bouteilles rendues et le montant, et le total à déduire. Il figure aussi sur la copie du bon de livraison.
- **Retours par catégorie** : le bouton **Consigne rendue** (bon de livraison et facture brouillon) ouvre une page avec un champ par catégorie. Sur la facture, on peut aussi saisir les bouteilles rapportées hors livraison (« rendues directement »). Chaque catégorie devient une ligne négative « Retour … » sur la facture brouillon. La quantité n'est pas limitée à la quantité livrée.
- **Retour de consigne sans livraison** : *Facturation > DoliConsigne > Retour de consigne* déduit les bouteilles rendues de la dernière facture brouillon du client, ou crée un avoir brouillon qui ne contient que la consigne.
- **TakePOS** : les lignes de consigne apparaissent automatiquement en caisse (aussi pour le client générique, voir la configuration). Un bouton « Consigne rendue » ouvre une fenêtre où saisir les bouteilles rapportées par catégorie, ajoutées à la vente en lignes négatives. Sans vente en cours (client qui rapporte des bouteilles sans rien acheter), une vente contenant seulement les retours est créée ; son paiement valide un avoir et enregistre le remboursement, même si le client n'a aucune facture précédente. Il en va de même pour un ticket où les bouteilles rendues valent plus que les achats : la différence est remboursée sur le moyen de paiement choisi et les produits vendus sortent du stock.
- **Solde par client** : consigne facturée, remboursée et restante, d'après les factures validées. Les factures abandonnées ne comptent pas.
- **Annonce des mises à jour** : la vérification des versions, dans la liste des modules, signale une nouvelle version de DoliConsigne.
- **Autonome** : ses propres triggers, hooks, tables et pages. Aucune dépendance à un autre module externe.
- Langues : français, anglais.

## Prérequis

- Dolibarr 20.0 ou plus récent (testé sur les versions 20 à 24)
- Module *Expéditions* pour les fonctions du bon de livraison
- PHP 7.4 ou plus récent
- Module *Factures* activé ; *TakePOS* pour les fonctions de caisse

## Installation

1. Téléchargez `module_doliconsigne-x.y.z.zip` depuis la [dernière release](https://github.com/jazzmasterdonkey/DoliConsigne/releases/latest) (pas l'archive « Source code ») et déposez-le dans *Accueil > Configuration > Modules > Déployer/Installer un module externe*. Vous pouvez aussi copier ce dossier dans `htdocs/custom/doliconsigne`.
2. Dans *Accueil > Configuration > Modules*, activez **DoliConsigne**. Après une mise à jour, désactivez-le puis réactivez-le pour enregistrer les nouvelles tables, hooks et attributs supplémentaires.
3. Dans *Configuration > Dictionnaires > Catégories de consigne*, créez vos catégories (code, libellé, montant dans votre devise). Le montant accepte le point ou la virgule.
4. Ouvrez la configuration du module : choisissez si la consigne est soumise à la TVA et à quel taux et, si besoin, le compte de vente des produits de consigne. Les produits de consigne et de retour de chaque catégorie sont créés automatiquement à la première utilisation (un bouton de la configuration les crée tout de suite).
5. Si la consigne n'est pas soumise à la TVA, utilisez un compte de bilan (dépôts reçus) plutôt qu'un compte de produits. Demandez conseil à votre comptable.
6. Remplissez le champ « Catégorie de consigne » de chaque vin.

### Mise à jour depuis la 1.x

À l'activation, chaque montant différent trouvé dans le champ « Consigne (par bouteille) » des produits devient une catégorie nommée « Consigne » suivi du montant et les produits y sont rattachés. L'ancien champ et ses données sont conservés, mais masqués. Les lignes automatiques existantes sont remplacées par celles des nouveaux produits de catégorie à la prochaine modification du brouillon. Les bouteilles rendues saisies sur un bon de livraison en 1.x sont attribuées à la seule catégorie livrée ; s'il y en a plusieurs, saisissez-les à nouveau.

## Utilisation

- **Vendre** : ajoutez les produits à une commande ou facture brouillon comme d'habitude. Les lignes de consigne apparaissent et se mettent à jour toutes seules. L'automatisme se désactive dans la configuration si vous préférez gérer les lignes à la main.
- **Reprendre des bouteilles** : avec le bouton **Consigne rendue** du bon de livraison ou de la facture brouillon, avec *Facturation > DoliConsigne > Retour de consigne*, ou avec le bouton de la caisse.
- **Annuler une vente** : créez un avoir à partir de la facture. Il reprend la consigne et les bouteilles rendues.
- **Suivre les consignes** : *Facturation > DoliConsigne > Solde de consigne*.

## Bons de livraison

La zone est ajoutée au PDF **après** sa génération par Dolibarr (hook `afterPDFCreation`) : elle fonctionne donc avec tous les modèles de bon de livraison et ne modifie aucun autre module. Deux emplacements, au choix dans la configuration :

- *En bas de la dernière page* : dessinée à une certaine distance du bas de la page (60 mm par défaut) sur un cadre blanc, assez haut pour le nombre de catégories livrées. Ajustez la distance à votre modèle pour que la zone tombe sous le tableau et au-dessus du texte libre et du pied de page.
- *Sur une page supplémentaire* : une page à part, sans risque de recouvrir quoi que ce soit.

Si le PDF ne peut pas être réécrit, l'original reste intact et l'erreur est journalisée. Quand le modèle ajoute une copie du document (pages marquées d'un mot, « COPIE » par défaut, modifiable dans la configuration), la zone est ajoutée à la dernière page de l'original **et** de la copie.

Les quantités rendues sont notées sur papier (dans les cases), puis saisies à l'écran avec le bouton **Consigne rendue**. Elles sont enregistrées par catégorie dans la table `llx_doliconsigne_return` ; l'enregistrement actualise les factures brouillon issues de la même commande.

## Fonctionnement

Chaque catégorie possède deux produits de type service créés par le module : le produit de consigne (libellé = libellé de la catégorie) et le produit de retour (« Retour » suivi de ce libellé). Leurs libellés suivent celui de la catégorie : les documents, les PDF et la caisse affichent une ligne par catégorie, sans deuxième ligne de texte. Les lignes de consigne portent le repère 500210 dans `special_code`, les lignes de retour 500211. Le module ne crée, ne modifie et ne supprime que les lignes portant ce repère ; les lignes ajoutées à la main et celles créées par *Retour de consigne* ne sont pas touchées. Le module n'agit que sur les brouillons : les documents validés ne sont jamais modifiés.

## PDF de facture : consigne rendue affichée comme une remise

Les modèles de facture de Dolibarr (vérifié sur `sponge`, 24.0.1) comptent toute ligne au total négatif comme une remise : le bloc des totaux affiche alors le total HT avant remise, le total des remises et le total HT. La ligne de consigne rendue est dans ce cas, son montant apparaît donc comme une remise. Le calcul est juste et la ligne est bien nommée dans le tableau. Pour retirer ces deux lignes du PDF, mettez `MAIN_HIDE_AMOUNT_DISCOUNT` à 1 dans *Configuration > Divers* (elles seront aussi masquées pour les vraies remises).

## Limites

- L'emplacement de la zone est un réglage : le module ne peut pas savoir où finit le tableau de votre modèle. Contrôlez un vrai bon de livraison et ajustez.
- Changer le montant d'une catégorie modifie les documents brouillon à leur prochaine modification, et immédiatement les chiffres de la zone du bon de livraison. Les factures validées ne sont jamais modifiées.
- La consigne n'est pas ajoutée après coup aux documents déjà validés.
- Le solde est un solde comptable : il ne vérifie pas qu'une bouteille rendue a bien été vendue à ce client.
- TakePOS : l'intégration a été testée dans un navigateur sur des installations vierges de Dolibarr 20 à 24 (vente, paiement en espèces et par carte, remboursement), sans imprimante ticket, chèque ni mode restaurant. Si un autre module remplace le ticket de caisse (hook `TakeposReceipt`), les lignes de consigne s'impriment comme ce module imprime les lignes de facture.

## Désinstallation

Désactiver le module conserve l'attribut supplémentaire et ses données. Les lignes de consigne existantes restent sur leurs documents.

## Licence

GNU General Public License v3.0 ou ultérieure, voir [LICENSE](LICENSE).
