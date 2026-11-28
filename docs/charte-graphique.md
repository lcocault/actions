# Charte graphique du portail

Cette charte formalise et harmonise la présentation existante du portail. Elle s’applique aux listes, détails, projets, matrice et agenda; elle ne modifie ni les données ni les règles métier.

## Tokens CSS

Les couleurs sont définies une seule fois dans `:root` de `public/assets/portal.css`; les règles visuelles les réutilisent par variables. Les gabarits ne contiennent pas de valeurs de couleur.

| Usage | Token(s) |
|---|---|
| Fond général, surfaces, bordures | `--color-background` (`#F9F9F7`), `--color-surface` (`#FFFFFF`), `--color-border` (`#D6D9DF`) |
| Texte et liens | `--color-text` (`#1B1F27`), `--color-text-secondary` (`#5B6372`), `--color-accent` (`#0B4F9C`) |
| Statuts | `--color-status-{todo,scheduled,in-progress,done}-{background,text}` |
| Catégories | `--color-category-{pro,perso}-{background,text}` |
| Priorité et dates | `--color-priority-filled`, `--color-priority-empty`, `--color-due-overdue`, `--color-due-today` |
| États transverses | Tokens `--color-focus`, `--color-danger`, `--color-{success,error,warning}-*`, `--color-table-heading` et `--color-navigation-hover` |
| Typographie | `--font-family-body`, `--font-size-*`, `--font-weight-*`, `--line-height-body` |
| Espacement, bordures et rayons | `--space-*`, `--border-*`, `--radius-*` |

La police de corps utilise la pile système; la taille de base est `1rem` et l’interligne `1.5`. Une échelle d’espacement en `rem` (de `0.25rem` à `2rem`) sert aux espacements usuels; les tailles spécifiques aux contrôles et indicateurs ont aussi leurs tokens. Les contrôles et les badges ont des rayons distincts (`0.25rem` et `0.75rem`). Les valeurs détaillées sont définies dans la feuille de style afin de garder un seul référentiel.

## Règles d’usage

- **Statut** : badge avec libellé visible obligatoire. `todo` est gris, `scheduled` bleu, `in_progress` ambre et `done` vert. Le statut ne dépend jamais de la couleur seule.
- **Importance** : une, deux ou trois barres pour `Mineure`, `Majeure` et `Critique`; les barres actives utilisent l’accent unique. Le libellé reste visible, y compris dans la matrice.
- **Date butée** : une date antérieure au jour courant est marquée « En retard » en rouge; la date du jour est marquée « Aujourd’hui » en ambre. Les autres dates restent neutres. La comparaison suit le jour `Europe/Paris` fourni par le portail.
- **Catégorie** : badge avec pictogramme et libellé; `Pro` est ardoise et `Perso` vert discret. Une tâche conserve sa catégorie issue de son projet.
- **Navigation** : bandeau distinct sur surface blanche; la page courante est signalée par `aria-current="page"`. Les liens de navigation n’ont pas de soulignement; un fond et un changement de texte visibles indiquent le survol. Les liens dans le contenu conservent leur soulignement natif.
- **Projet** : la colonne conserve les retours à la ligne entre mots et ne coupe pas un mot au milieu.
- **Agenda** : les mêmes badges de catégorie et de statut s’appliquent aux événements et aux tâches planifiées.

Les pictogrammes de catégorie sont des glyphes Unicode décoratifs masqués aux lecteurs d’écran; le libellé demeure exposé. Les barres de priorité sont également décoratives et le texte d’importance reste visible.

## Contrastes

Ratios calculés selon la formule de luminance relative WCAG 2.1, pour du texte normal (minimum AA : 4,5:1). Les valeurs sont arrondies à deux décimales.

| Texte / fond | Contraste |
|---|---:|
| `todo` `#4B5563` / `#F3F4F6` | 6,87:1 |
| `scheduled` `#2563EB` / `#EAF1FE` | 4,56:1 |
| `in_progress` `#B45309` / `#FEF3C7` | 4,51:1 |
| `done` `#15803D` / `#DCFCE7` | 4,57:1 |
| `Pro` `#334155` / `#E2E8F0` | 8,40:1 |
| `Perso` `#3F6B45` / `#E3EFE4` | 5,22:1 |
| Échéance dépassée `#B91C1C` / surface `#FFFFFF` | 6,47:1 |
| Échéance du jour `#B45309` / surface `#FFFFFF` | 5,02:1 |
| Texte `#1B1F27` / fond général `#F9F9F7` | 15,66:1 |
| Texte `#1B1F27` / surface `#FFFFFF` | 16,51:1 |
| Texte `#1B1F27` / en-tête de tableau `#EEF0F3` | 14,46:1 |
| Texte secondaire `#5B6372` / fond général `#F9F9F7` | 5,74:1 |
| Texte secondaire `#5B6372` / surface `#FFFFFF` | 6,05:1 |
| Accent `#0B4F9C` / fond général `#F9F9F7` | 7,62:1 |
| Accent `#0B4F9C` / surface `#FFFFFF` | 8,04:1 |
| Texte blanc / bouton accent `#0B4F9C` | 8,04:1 |
| Texte blanc / bouton danger `#B91C1C` | 6,47:1 |
| Accent `#0B4F9C` / fond de navigation `#EAF1FE` | 7,09:1 |
| Accent `#0B4F9C` / en-tête de tableau `#EEF0F3` | 7,04:1 |
| Accent `#0B4F9C` / fonds succès, erreur et avertissement | 6,98:1; 6,72:1; 7,29:1 |
| Succès `#14522A` / `#E3F3E6` | 8,03:1 |
| Erreur `#7A1013` / `#FBE6E6` | 9,19:1 |
| Avertissement `#5C3B00` / `#FFF3D6` | 9,15:1 |

Les libellés, les pictogrammes et le texte explicite d’échéance restent présents afin que les signaux ne reposent pas sur la couleur seule.
