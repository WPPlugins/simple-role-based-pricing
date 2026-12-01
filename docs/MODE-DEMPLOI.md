# Mode d’emploi — Simple Role Based Pricing

*Version 2.7.1*

Référence du quotidien. Si ce document est clair, vous pouvez faire tourner des prix gros, VIP ou membres sans toucher au PHP.

English version: [USER-GUIDE.md](USER-GUIDE.md)

---

## 1. À quoi sert le plugin ?

**Simple Role Based Pricing** change le prix WooCommerce payé par un client **connecté**, selon son rôle WordPress.

Le geste du jour est court :

1. ouvrir **WooCommerce → Réglages → Role Based Pricing** ;
2. choisir un rôle ;
3. **activer** la règle ;
4. choisir un pourcentage, un montant fixe, ou un prix final ;
5. enregistrer.

Le reste (catégories, dates, exception sur un compte) est optionnel. On n’ouvre ces blocs que lorsque le catalogue n’est pas « un tarif pour tout le rôle ».

Le plugin ne crée pas de rôles. S’il vous faut un rôle `wholesale`, créez-le dans WordPress (ou un éditeur de rôles), puis tarifez-le ici.

---

## 2. Prérequis

- **WooCommerce** 8.0 ou plus (testé jusqu’à 11.0).
- WordPress 5.0 ou plus (testé jusqu’à 7.1).
- PHP 7.4 ou plus.
- Les clients qui doivent voir un prix de rôle doivent être **connectés** et avoir ce rôle.

Sans règle (visiteur non connecté, rôle désactivé), le prix déjà porté par le produit reste, y compris un prix posé par une autre extension.

---

## 3. Configurer un rôle (pas à pas)

Une fois par rôle à tarifer.

1. **WooCommerce → Réglages → Role Based Pricing**.
2. **Select Role** — le reste de la page concerne ce rôle jusqu’à l’enregistrement.
3. **Enable** — désactivé = le rôle est ignoré, même si des valeurs sont remplies.
4. **Apply To**
   - **All Products** — une remise pour tout le catalogue.
   - **Specific Categories** — seulement les produits des catégories choisies. Chaque catégorie peut rester en **Global** (défaut du rôle) ou avoir son propre type / valeur.
5. **Type et valeur**
   - **Percentage** — `20` = −20 % sur le prix régulier.
   - **Fixed amount** — on retranche ce montant dans la devise de la boutique.
   - **Fixed price** — le client paie exactement ce montant.
6. **Planning** (optionnel) — date/heure de début et/ou de fin. Vide = pas de calendrier, la règle tient tant que Enable est à on.
7. **Enregistrer les modifications**.

Le tableau **Overview** en bas résume tous les rôles : activé ou non, type, valeur, tout le catalogue ou catégories, planifié / actif / expiré.

Vous pouvez replier ou réordonner les blocs de cet écran. Cela ne change que *votre* mise en page d’admin. Ça ne change pas les prix. **Generate with AI** est sous Overview ; la **carte de mise en page** (Page layout map) est le dernier bloc (repliée par défaut). Les deux figurent dans le panneau Context pour y aller d’un clic.

---

## 4. Qui paie quoi (priorité)

Quand plusieurs prix pourraient s’appliquer, l’ordre est :

1. **Promo WooCommerce native** sur le produit — la règle de rôle **ne se superpose pas** à un prix soldé.
2. **Prix saisi sur le produit ou la variation pour ce rôle** — seulement avec les options avancées activées (section 10).
3. **Prix individuel** — défini sur le profil WordPress (voir plus bas). Il bat le rôle.
4. **Règle de catégorie** — si Apply To = catégories et que le produit est dans une catégorie sélectionnée.
5. **Règle « tous les produits »** du rôle — si Apply To = all products.
6. **Aucune règle** — invité, rôle désactivé, produit hors des catégories choisies. Le prix déjà porté par le produit reste.

Produits variables : chaque **variation** est tarifée, et le parent affiche la fourchette min–max des prix que **ce client** paie.

Panier : les totaux sont recalculés à la connexion, donc un panier invité prend le prix de rôle après login.

L’admin et les appels REST d’un gestionnaire de boutique gardent les prix catalogue (exports et back-office restent propres).

---

## 5. Un utilisateur, un prix différent de son rôle

Quand un seul compte ne doit pas suivre le rôle :

1. **Utilisateurs →** modifier le profil.
2. Trouver **Simple Role Based Pricing - Individual**.
3. Choisir un type et une valeur, ou **None (Use Role Default)** pour retirer l’exception.
4. Mettre à jour l’utilisateur.

Cette exception s’applique à tout le catalogue pour ce compte. Elle n’utilise pas le sélecteur de catégories.

---

## 6. Cas typiques

**Gros −20 % partout**  
Rôle `wholesale`, Enable on, Apply To = All Products, Percentage, `20`. Pas de dates.

**Membres : −10 % sur une catégorie, −25 % sur une autre**  
Apply To = Specific Categories. Sélectionner les deux. Défaut du rôle à 10 % (c’est **Global**). Sur la seconde catégorie, passer type/valeur à 25 %.

**Semaine staff**  
Enable on, renseigner les dates dans Planning. Hors fenêtre, la règle est ignorée même si Enable reste on.

**Un VIP au prix fixe**  
Laisser la règle de rôle. Sur le profil de cet utilisateur : Fixed price + le montant.

---

## 7. Si un prix a l’air faux

- Vérifier que le client est connecté et a bien le rôle configuré (Utilisateurs → son profil).
- Vérifier qu’**Enable** est on pour ce rôle et que vous avez cliqué **Enregistrer**.
- Si le produit est **en promo** dans WooCommerce, la promo gagne. Terminer la promo, ou tester avec un produit non soldé.
- Si Apply To = catégories, le produit doit être dans une catégorie sélectionnée (les variations héritent des catégories du parent).
- Si des dates de Planning sont saisies, regarder le statut dans Overview : Scheduled / Active / Expired.
- Si une exception individuelle est posée sur l’utilisateur, elle bat le rôle — la vider pour tester la règle de rôle.

Les logs de debug ne s’écrivent que si `WP_DEBUG` et `WP_DEBUG_LOG` sont à true. Les messages vont dans le `wp-content/debug.log` standard de WordPress, préfixés par `[simple-role-based-pricing]`. Laisser le debug éteint en production sauf diagnostic.

---

## 8. Ce que ce plugin ne fait pas

- Il ne cache pas les prix ni le bouton Ajouter au panier, sauf si vous activez **Visiteurs non connectés** dans les options avancées.
- Il ne crée pas de rôles.
- Il ne modifie pas les prix depuis la liste produits (pas de Quick Edit / édition groupée).
- Il ne se superpose pas à un prix soldé WooCommerce.

Ce sont d’autres jobs. Ici le job est : **ce rôle paie ce prix**.

---

## 9. IA (WordPress 6.9+)

À partir de WordPress 6.9, un assistant IA peut piloter les mêmes règles de rôle. Un champ sur l’écran de réglages fait la même chose. Le moteur de prix ne change pas.

**Sur l’écran de réglages**

**WooCommerce → Réglages → Role Based Pricing** : sous Overview, le bloc **Generate with AI** (aussi dans le panneau Context) propose un champ texte et **Generate** qui enregistrent une règle à partir d’une phrase (exemple : « Set all subscriber products to 50% off »). Generate enchaîne trois contrôles (connecteur, lecture de la phrase, enregistrement). Sans le plugin AI, ce n’est qu’une courte note avec un lien.

**Prérequis**

- WordPress **6.9 ou plus** (Abilities API). WordPress 5.0–6.8 ignore ces abilities ; l’écran de réglages reste le seul levier.
- Le plugin officiel [AI](https://wordpress.org/plugins/ai/) et un connecteur, pour un usage en conversation.
- Un compte qui peut **gérer WooCommerce** (gestionnaire de boutique ou administrateur).

**Abilities**

1. `simple-role-based-pricing/set-role-discount` — créer ou mettre à jour une règle de rôle (tout le catalogue, ou des catégories).
2. `simple-role-based-pricing/get-role-pricing` — lire les règles déjà enregistrées (slug de rôle optionnel ; seulement les lignes existantes en base).
3. `simple-role-based-pricing/remove-role-discount` — supprimer une règle de rôle (ne supprime pas le rôle WordPress).

**Exemples de phrases** (génériques — n’importe quel rôle, type et valeur)

- « Mets tous les produits du rôle subscriber à −50 %. »
- « Pour wholesale, retranche 10 en montant fixe, seulement sur la catégorie Hoodies. »
- « Quel tarif est enregistré pour le rôle wholesale ? »
- « Enlève la remise du rôle subscriber. »

Entrées de `set-role-discount` : `role` (slug), `discount_type` (`percentage` / `fixed` / `fixed_price`), `discount_value`, `categories` optionnel (IDs, slugs ou noms `product_cat` ; vide = tout le catalogue), `date_start` / `date_end` optionnels, `enabled` optionnel (défaut true).

---

## 10. Options avancées (facultatif)

L’écran de base reste aussi simple qu’avant. Si vous avez besoin de plus, cochez **Options avancées** sous **WooCommerce → Réglages → Role Based Pricing** puis enregistrez. Décochez : le plugin revient aussitôt au comportement de base ; ce que vous avez saisi est conservé, pas supprimé.

- **Visiteurs non connectés** : masque les prix et le bouton Ajouter au panier ; le visiteur voit un lien « Connectez-vous pour voir les prix » (texte modifiable). Cela masque les prix dans les pages de la boutique ; ce n’est pas une protection de vos données.
- **Prix montré aux clients connectés** : prix normal barré puis leur prix (par défaut), ou leur prix seul.
- **Client avec plusieurs rôles** : le premier rôle qui a une règle l’emporte (par défaut), ou le prix le plus bas l’emporte.
- **Sous-catégories** : une règle sur une catégorie couvre aussi ses sous-catégories.
- **Prix par rôle sur un produit ou une variation** : sous le prix promo, un champ par rôle. Le prix saisi là l’emporte sur la règle du rôle. Une promo WooCommerce native l’emporte encore sur lui.
- **CSV** : dans **Produits → Exporter / Importer**, une colonne par rôle, nommée `Role price: <slug du rôle>`. À l’import, une cellule vide laisse le prix tel quel ; pour retirer un prix, videz le champ sur le produit.
