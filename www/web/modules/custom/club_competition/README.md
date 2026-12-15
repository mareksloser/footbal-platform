# Club Competition

Turnaje a soutěže pořádané klubem: skupiny každý s každým (i liga),
play-off s volným losem a zápasem o 3. místo, postupy mezi fázemi.

## Instalace

```
drush en club_competition && drush cr
```

*Obsah › Soutěže* (`/admin/content/competition`). Oprávnění
**Spravovat soutěže a turnaje**.

## Jak to funguje

Soutěž = účastníci + fáze. Každá fáze má formát a ví, kdo v ní hraje:

- **Všichni účastníci**: podle nasazení (1 = nejsilnější, bez nasazení až na konci),
- **Postupující z předchozí fáze**: nejdřív všichni první, pak druzí …

Každé místo v zápase má *zdroj* (`p:12` účastník, `g:3:A:2` 2. místo skupiny A,
`w:45` / `l:45` vítěz / poražený zápasu). Po uložení výsledku se soutěž
přepočítá a týmy se doplní, jakmile je zdroj jasný. Skupina se počítá až po
odehrání všech jejích zápasů. Oprava výsledku se promítne i do dalších kol.

## Formáty

| Formát | Nastavení |
|---|---|
| Každý s každým | počet skupin (rozdělení „hadem“ podle nasazení), jednokolově / dvoukolově, kolik postupuje |
| Play-off | velikost pavouka (chybějící = volný los pro nejvýš nasazené), zápas o 3. místo |

Postup 1. a 2. místa z 2, 4, 8 … skupin do play-off se kříží A1–B2, C1–D2 |
B1–A2, D1–C2, takže týmy ze stejné skupiny se potkají nejdřív ve finále.
Jinak se nasazuje standardně (1–8, 4–5, 2–7, 3–6).

Remíza v play-off: zapište penalty, jinak zápas nemá vítěze.

Bodování (3/1/0) a pořadí kritérií při rovnosti bodů
(`points,h2h,gd,gf,wins`) se nastavuje u soutěže.

## Příklad: 12 týmů, 4 skupiny, play-off

1. Přidat soutěž, 12 účastníků s nasazením.
2. Fáze **Skupiny**: Každý s každým, 4 skupiny, postupuje 2.
3. Fáze **Play-off** (pořadí 1): Play-off, Postupující z předchozí fáze, zápas o 3. místo.
4. U obou fází **Vygenerovat zápasy**. Pavouk je vidět hned („1. sk. A – 2. sk. B“).
5. Zapisovat výsledky (*Správa › Zápasy › Upravit*), zbytek se doplní sám.

Veřejná stránka: `/soutez/{id}` (jen zveřejněné soutěže).

## Vlastní formát

Plugin v `src/Plugin/CompetitionFormat` libovolného modulu s atributem
`#[CompetitionFormat(id, label, layout: 'groups'|'bracket')]`, implementuje
`FormatInterface::generate()` (rozpis) a `exits()` (kdo postupuje).
