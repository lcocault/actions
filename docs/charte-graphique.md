# Charte graphique du portail

**Validé** : palette et critères de l’issue #34, icônes et info-bulles de l’issue #35, densité de l’issue #36, mode sombre #39. **Existant** : application dans `public/assets/portal.css` aux listes, détails, formulaires, projets, matrices, agenda et connexion.

## Couleurs et usages

Toutes les couleurs du portail sont des variables CSS; les gabarits n’en définissent pas. Les valeurs suivantes sont les valeurs effectives claires. `button-background`, `danger-border` et `now-line` valent respectivement `#6B3FA0`, `#B91C1C` et `#B91C1C`.

| Variables `--color-*` | Valeurs | Usage |
|---|---|---|
| `background`, `surface`, `border` | `#F4F0FA`, `#FCFAFF`, `#CFC3E0` | Fond général, cartes/tableaux/filtres/champs, séparateurs décoratifs |
| `field-border` | `#8C7BA8` | Bordures des champs texte, mot de passe, nombre, date, datetime-local, listes et zones de texte |
| `text`, `text-secondary` | `#241B33`, `#5D5370` | Texte courant et indications |
| `accent`, `button-text` | `#6B3FA0`, `#FFFFFF` | Liens, boutons principaux et texte de ces boutons |
| `header-background`, `header-text` | `#3B1F5C`, `#F3ECFB` | Bandeau, marque et liens de navigation |
| `navigation-hover`, `navigation-text-active` | `#5B3488`, `#FFFFFF` | Survol et page courante (`aria-current`), anneau intérieur de page courante |
| `focus`, `focus-outer` | `#C026D3`, `#FFFFFF` | Focus clavier, anneau externe blanc dans le bandeau et sur le lien d’évitement |
| `danger` | `#B91C1C` | Bouton de suppression, bordure de champ invalide |
| `success-background`, `success-text` | `#E3F3E6`, `#14522A` | Message de succès |
| `error-background`, `error-text` | `#FBE6E6`, `#7A1013` | Message/récapitulatif d’erreur et texte d’erreur |
| `warning-background`, `warning-text`, `warning-border` | `#FFF3D6`, `#5C3B00`, `#8A4B00` | Avertissement de réouverture |
| `table-heading` | `#ECE6F3` | Fond des en-têtes de tableaux |
| `status-todo-background`, `status-todo-text` | `#ECE6F3`, `#4E4560` | Badge À faire |
| `status-scheduled-background`, `status-scheduled-text` | `#DDF3F1`, `#0F6B66` | Badge Planifiée |
| `status-in-progress-background`, `status-in-progress-text` | `#FDF0D2`, `#8A4300` | Badge En cours |
| `status-done-background`, `status-done-text` | `#DCF5E3`, `#166534` | Badge Terminée |
| `category-pro-background`, `category-pro-text` | `#E3E7F0`, `#33415C` | Badge Pro |
| `category-perso-background`, `category-perso-text` | `#F5E4F0`, `#6B2F5E` | Badge Perso |
| `priority-empty`, `priority-filled` | `#CFC3E0`, `#6B3FA0` | Barres de priorité inactives et actives |
| `due-overdue`, `due-today` | `#B91C1C`, `#A14A00` | Échéance dépassée et échéance du jour |

Il n’existe pas d’état métier « bloquée » affiché : les couleurs `#FCE7EC` / `#9F1239` prévues par #34 ne sont pas appliquées à un nouvel état.

### Palette sombre effective

Le cookie `actions_theme` choisit Automatique, Clair ou Sombre; en automatique, `prefers-color-scheme` reste actif. `color-scheme` adapte les contrôles natifs. Sans cookie ou sans prise en charge du média, le repli est automatique puis clair. Aucun script ne choisit le thème.

| Variables `--color-*` | Valeurs sombres |
|---|---|
| background; surface; border; field-border | `#17121F`; `#211A2C`; `#60546F`; `#9182A9` |
| text; text-secondary; accent; button-background; button-text | `#EDE7F6`; `#B8ADCB`; `#C4A5F5`; `#7C4DCC`; `#FFFFFF` |
| header-background; header-text; navigation-hover; navigation-text-active | `#2A1C40`; `#EDE7F6`; `#503478`; `#FFFFFF` |
| focus; focus-outer; danger; danger-border; now-line | `#D35EE6`; `#FFFFFF`; `#A82032`; `#FF8A8A`; `#FF8A8A` |
| success-background; success-text | `#173327`; `#A0E9B5` |
| error-background; error-text | `#321C27`; `#FFB5B5` |
| warning-background; warning-text; warning-border | `#3D2A0A`; `#F6C766`; `#F6C766` |
| table-heading | `#30243F` |
| status-todo-background; status-todo-text | `#2E2738`; `#D9D1E6` |
| status-scheduled-background; status-scheduled-text | `#0F3A38`; `#7EDDD3` |
| status-in-progress-background; status-in-progress-text | `#3D2A0A`; `#F6C766` |
| status-done-background; status-done-text | `#123A22`; `#86E0A3` |
| category-pro-background; category-pro-text | `#2A3244`; `#C9D3E6` |
| category-perso-background; category-perso-text | `#3A2236`; `#EBB8DD` |
| priority-empty; priority-filled; due-overdue; due-today | `#60546F`; `#C4A5F5`; `#FF8A8A`; `#F5B25C` |

Adaptations à la référence #39 : bordure de champ éclaircie (`#7D6F93` ne suffit pas sur toutes les surfaces), focus `#D35EE6` compatible avec son anneau blanc, fonds distincts pour boutons/blocs et liens, rouge distinct pour bouton et bordure/heure. La palette « bloquée » ne crée pas de statut. Le trait d'heure possède un halo blanc pour rester visible sur les blocs; son centre rouge reste visible sur l'axe.

La police de corps utilise la pile système; taille de base `.9375rem` (15 px avec une taille racine de 16 px), interligne 1,4, textes secondaires et effort de matrice à `.8125rem` (13 px à la même taille racine). Les tailles suivent la préférence de police du navigateur. Les tokens `--font-*`, `--space-*`, `--border-*`, `--radius-*` et `--layout-*` sont définis dans la feuille. Les champs sont à 16 px minimum sur mobile. Les champs de planification actuels restent de type `text` pour saisir explicitement le décalage UTC; `datetime-local` est également stylé sans modifier les vues.

## Règles d’usage

- **Statut** : dans la liste des tâches, pastille à icône distincte par état; son nom complet est accessible et disponible en info-bulle. Ailleurs le libellé visible est conservé; pas de signal par la seule couleur.
- **Importance** : une, deux ou trois barres pour Mineure, Majeure et Critique. Dans la liste des tâches, pastille compacte focalisable avec nom accessible et info-bulle; ailleurs, libellé visible et barres décoratives.
- **Date butée** : « En retard » avant le jour courant, « Aujourd’hui » le jour même; comparaison selon le jour `Europe/Paris` fourni par le portail.
- **Catégorie** : pastille à icône dans les listes de tâches et projets, avec nom complet accessible et info-bulle. Ailleurs, notamment dans l’agenda, pictogramme décoratif et libellé Pro ou Perso visibles; catégorie héritée du projet.
- **Navigation** : page courante signalée par `aria-current="page"` et un anneau blanc intérieur de 2 px, même au survol ou au focus; le survol seul change le fond et le texte mais ne reçoit pas cet anneau. Les liens de navigation restent sans soulignement, ceux du contenu restent soulignés. Le bouton de déconnexion conserve son fond accent et reçoit une bordure blanche sur le bandeau sombre.
- **Projet** : la colonne conserve les retours entre mots sans couper les mots. Dans la liste des tâches, un nom exceptionnellement long sans espace peut défiler horizontalement dans sa cellule, focalisable au clavier, plutôt que d’élargir la page.
- **Focus** : sur les surfaces claires, contour magenta de 3 px décalé de 2 px. Dans le bandeau et sur le lien d’évitement, anneau magenta intérieur de 3 px et contour blanc externe de 3 px, y compris pour Déconnexion. Le lien d’évitement apparaît à 8 px des bords au focus pour ne pas couper son indicateur. Le blanc adjacent au bandeau garantit le contraste là où le magenta seul ne suffit pas.

## Icônes et info-bulles

- Actions compactes : crayon Modifier, corbeille Supprimer, triangle Démarrer, coche Terminer, calendrier Planifier/Replanifier, flèche circulaire Remettre à faire/Rouvrir. Les confirmations « Supprimer définitivement » et « Rouvrir quand même » gardent leur libellé accessible et leur formulaire; Supprimer garde le fond danger. Les noms accessibles des actions de la liste des projets conservent le nom du projet.
- Pastilles : cercle avec tiret À faire, calendrier Planifiée, horloge En cours, coche Terminée; mallette Pro, maison Perso. Les pastilles non interactives sont focalisables pour afficher leur libellé au clavier.
- Les SVG sont décoratifs (`aria-hidden`); les libellés complets sont fournis par `aria-label`. Au survol ou au focus clavier, une info-bulle CSS reprend le libellé; elle est placée dans la fenêtre et sa largeur est limitée pour éviter la coupure aux bords. Les pastilles de liste et nombres de matrice mesurent au moins 28 × 28 px sur grand écran, 44 × 44 px sur mobile; les actions à icône conservent 44 × 44 px. Aucun JavaScript n’est nécessaire. Les nombres de la matrice restent des liens de navigation, pas des boutons d’action.
- `src/Portal/Views/icon.php` contient les dessins SVG originaux du projet, intégrés directement dans le HTML et mis à disposition sous **CC0 1.0 Universal**; le texte de la licence figure dans `public/assets/ICONS-LICENSE.txt`. Aucun chargement de sprite, CDN, police d’icônes ni compilation.
- **Limites** : l’info-bulle fixe n’est pas elle-même survolable ni refermable avec Échap; au tactile, il n’est pas garanti de pouvoir la consulter avant l’activation. Les noms accessibles restent disponibles. La politique de sécurité actuelle interdit les scripts; une amélioration progressive nécessiterait de réexaminer cette politique et de préserver l’activation sans JavaScript.

## Densité et disposition

- Les espacements, titres, tableaux, champs et sections utilisent les tokens resserrés; les couleurs et contrastes ne changent pas.
- Les filtres de tâches sont un panneau `<details>` natif repliable, ouvert quand un filtre est actif, notamment « Masquer les tâches terminées » à l’accès standard. À partir de 60 rem, les cinq listes, les deux cases, Filtrer et Réinitialiser sont sur une même rangée; leurs libellés peuvent occuper plusieurs lignes et l’explication de l’échéance reste visible en dessous. En dessous de 60 rem, les contrôles se répartissent sur plusieurs lignes. Un nom de projet très long peut être tronqué dans le contrôle natif fermé; le résumé des filtres actifs reprend sa valeur entière.
- L’en-tête du tableau des tâches reste visible au défilement. Jusqu’à 48 rem, les colonnes secondaires sont regroupées dans « Autres informations », panneau natif par tâche, avec libellés et liens conservés; le titre et ce panneau ont une cible de 44 px de haut. Sur grand écran, les informations du détail sont présentées en deux paires libellé/valeur par ligne; les textes longs reviennent à la ligne.
- Les cellules de matrices et la synthèse projet profitent des espacements réduits; le calendrier de l’agenda n’est pas restructuré.

### Mesure représentative

Chromium 157, fenêtre 1 280 × 800, sans défilement initial : même gabarit PHP `task_list`, mêmes options et CSS avant/après, bandeau représentatif, 40 tâches « Préparer le dossier client N », Pro/Perso, projet « Projet Alpha », importance Majeure, état À faire, échéance 10/12/2026, périodicité vide. Comptage des seules lignes dont le haut et le bas sont dans la fenêtre; largeur de document 1 280 px dans tous les cas.

| Cas | Avant | Après |
|---|---:|---:|
| Accès standard simulé, `hide_done` actif, panneau visible/ouvert et résumé des filtres | 4 lignes | 8 lignes (+100 %) |
| Aucun filtre, panneau initialement fermé | 4 lignes | 12 lignes (+200 %) |

Avant, le contournement CSS affichait les champs même lorsque `<details>` était fermé. Après, dans le premier cas le panneau est réellement ouvert, sans le replier pour mesurer; dans le second il est réellement fermé. Hauteur de ligne : 64,5 → 42,5 px; texte courant : 16/24 → 15/21 px. Ces chiffres dépendent du contenu, de la police, du navigateur et des filtres; ils ne constituent pas une garantie pour les tâches longues ou planifiées.

## Contrastes

Luminance relative WCAG 2.1, rapports arrondis à deux décimales; minimum 4,5:1 pour le texte normal et 3:1 pour les composants et indicateurs de focus. Les ratios sont calculés avant arrondi.

| Texte / fond | Contraste |
|---|---:|
| Texte / fond général; surface; en-tête de tableau | 14,61:1; 15,83:1; 13,43:1 |
| Texte secondaire / fond général; surface | 6,36:1; 6,90:1 |
| Accent (liens) / fond général; surface; en-tête de tableau | 6,57:1; 7,12:1; 6,04:1 |
| Accent (liens) / fonds succès; erreur; avertissement | 6,41:1; 6,18:1; 6,70:1 |
| Blanc / bouton accent (dont Déconnexion); bouton danger | 7,38:1; 6,47:1 |
| Texte du bandeau / bandeau | 11,85:1 |
| Blanc / navigation courante ou survolée | 9,16:1 |
| À faire; Planifiée; En cours; Terminée / fonds respectifs | 7,33:1; 5,48:1; 6,44:1; 6,18:1 |
| Pro; Perso / fonds respectifs | 8,26:1; 7,86:1 |
| Échéance dépassée / surface; fond général | 6,24:1; 5,76:1 |
| Échéance du jour / surface; fond général | 5,80:1; 5,35:1 |
| Succès; erreur; avertissement / fonds respectifs | 8,03:1; 9,19:1; 9,15:1 |
| Texte d’erreur / surface; fond général | 10,60:1; 9,78:1 |

| Élément / fond adjacent | Contraste |
|---|---:|
| Bordure de champ / surface; fond général | 3,67:1; 3,39:1 |
| Bordure de champ invalide / surface; fond général | 6,24:1; 5,76:1 |
| Bordure d’avertissement / son fond | 6,17:1 |
| Focus magenta / surface; fond général; en-tête de tableau | 4,54:1; 4,19:1; 3,85:1 |
| Focus magenta / fonds succès; erreur; avertissement | 4,09:1; 3,94:1; 4,27:1 |
| Focus blanc externe / bandeau; navigation courante; bouton accent | 13,67:1; 9,16:1; 7,38:1 |
| Anneau blanc intérieur de page courante / son fond; bandeau | 9,16:1; 13,67:1 |
| Bordure blanche de Déconnexion / bandeau; bouton accent | 13,67:1; 7,38:1 |

Le magenta seul ne suffit pas sur le bandeau (2,90:1) ni sur la navigation courante (1,95:1). L’anneau blanc externe contraste avec le fond adjacent et avec le magenta (4,71:1), notamment lorsque le lien d’évitement recouvre le bandeau. Le fond de page courante seul ne contraste qu’à 1,49:1 avec le bandeau; son anneau intérieur blanc fournit le repère contrasté, indépendamment du focus. Les séparateurs et barres inactives sont décoratifs; les libellés, pictogrammes et messages explicites portent l’information.

### Contrastes effectifs en sombre

Rapports calculés sur les valeurs exactes, arrondis ensuite. Les couples couvrent aussi icônes portant les libellés, info-bulles (texte/surface), matrice et liste d'agenda. Le blanc sur fond de bloc vaut 5,54; les repères horaires utilisent texte/surface. Les traits de grille et barres inactives sont décoratifs; la liste détaillée et les noms indiquent les informations.

| Premier token / fonds (dans l'ordre) | Ratios |
|---|---|
| text / background, surface, table-heading | 15,19; 13,90; 11,98 |
| text-secondary / background, surface | 8,64; 7,91 |
| accent / background, surface, table-heading, success-background, error-background, warning-background | 8,79; 8,05; 6,93; 6,53; 7,55; 6,55 |
| button-text / button-background, danger | 5,54; 7,20 |
| header-text / header-background | 12,97 |
| navigation-text-active / navigation-hover, header-background | 9,98; 15,69 |
| status-todo-text / status-todo-background | 9,71 |
| status-scheduled-text / status-scheduled-background | 7,83 |
| status-in-progress-text / status-in-progress-background | 8,66 |
| status-done-text / status-done-background | 7,98 |
| category-pro-text / category-pro-background | 8,51 |
| category-perso-text / category-perso-background | 8,50 |
| due-overdue / surface, background | 7,41; 8,10 |
| due-today / surface, background | 9,13; 9,98 |
| success-text / success-background | 9,63 |
| error-text / error-background, surface, background | 9,41; 10,03; 10,96 |
| warning-text / warning-background | 8,66 |
| field-border / surface, background, header-background | 4,78; 5,22; 4,46 |
| danger-border / surface, background, error-background, danger | 7,41; 8,10; 6,95; 3,17 |
| warning-border / warning-background | 8,66 |
| focus / surface, background, table-heading, success-background, error-background, warning-background, focus-outer | 5,22; 5,70; 4,49; 4,23; 4,89; 4,25; 3,22 |
| focus-outer / header-background, navigation-hover, button-background | 15,69; 9,98; 5,54 |
| button-background / surface, background | 3,04; 3,32 |
| priority-filled / surface, background | 8,05; 8,79 |
| now-line / surface | 7,41 |

Dans les deux thèmes, le halo blanc de la ligne d'heure contraste avec les blocs (7,38 en clair, 5,54 en sombre), et son centre avec la surface (6,24 et 7,41). La bordure du sélecteur dans le bandeau contraste à 3,59 en clair et 4,46 en sombre. La bordure de danger claire est confondue avec son fond; ce fond contraste avec la surface à 6,24 et porte un texte blanc à 6,47.

## Grille hebdomadaire

**Existant** : la grille utilise l'accent et le texte blanc de la charte (7,38:1), sans numéros ni courbes. Les jours partagent la largeur; un lien explicite par en-tête mène à la liste détaillée. Les blocs d'au moins 16 minutes affichent aussi leurs libellés en chevauchement, sauf si leur largeur physique est inférieure ou égale à 44 px; les alertes textuelles précèdent la catégorie et le titre. La plage compacte utilise les heures réelles et les flèches près du titre signalent les continuations. La liste fournit les bornes complètes. La largeur SVG varie sans redimensionner sa hauteur ni ses libellés.

**Validé pour #37** : à 1 280 px de large, zoom 100 % et taille racine par défaut, les sept jours et leurs repères sont visibles sans défilement horizontal de la grille ni de la page, même avec des chevauchements. À partir de 40 rem et en dessous de cette largeur, un défilement horizontal peut être nécessaire. Quand la place le permet, les blocs montrent le titre, `HH:MM–HH:MM`, la catégorie et les alertes, sans dépendre de la couleur seule. Pour les blocs trop courts ou étroits, une liste détaillée visible par jour fournit les informations complètes; un lien explicite et focalisable depuis chaque en-tête de jour y renvoie, et chaque tâche de la liste est liée à son détail. Les portions avant 07 h et après 21 h restent signalées. Le trait d'heure courante reste un instantané au chargement, également explicité dans la liste.

Sous 40 rem, seule la liste chronologique par jour est affichée; elle conserve les liens, les heures complètes et les alertes, sans défilement horizontal. La géométrie SVG est calculée côté serveur; les couleurs et la mise en page restent dans la feuille CSS locale, sans style en ligne ni JavaScript.
