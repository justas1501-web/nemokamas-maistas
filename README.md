# Nemokamas maistas Lietuvoje · BETA

Nemokama programėlė, padedanti benamiams ir sunkiai besiverčiantiems žmonėms rasti nemokamą maistą, nakvynę ir pagalbą Lietuvoje.

*A free web app that helps homeless and low-income people in Lithuania find free meals, food parcels, night shelters and help. English below.*

**Sukūrė:** Justas Sveikackas, 2026 · padedant dirbtinio intelekto asistentui Claude (Anthropic)

---

## Ką programėlė moka

- Rodo artimiausią nemokamo maisto vietą ir kas atidaryta **dabar**
- „Šiandien pavalgyti“: kur galima pavalgyti dabar ir vėliau šiandien
- Kelias gatvėmis su rodyklėmis ir žingsnis po žingsnio nurodymais
- „Ar spėsite?“: įspėja, jei vieta užsidarys, kol nueisite
- Savaitės grafikas pagal miestą
- Veikia **be interneto** (atsisiunčiama visa programėlė vienu failu)
- A4 lapai spausdinimui kiekvienam miestui
- 4 kalbos: lietuvių, anglų, rusų, ukrainiečių
- Paieška pagal miestą, gatvę ar pavadinimą
- Didelis šriftas, tamsus režimas
- 112 ir nemokamos pagalbos linijos visada vienu paspaudimu
- Galima **įdiegti į telefoną** kaip programėlę (su ikona pradžios ekrane) — po pirmo apsilankymo veikia be interneto
- Pranešimai apie klaidas ir naujas vietas keliauja tiesiai į šio GitHub puslapio **Issues**

**Privatumas:** programėlė niekur nesiunčia jūsų vietos ar kitų duomenų. Nėra slapukų, reklamų ar sekimo. Vieta ir pasirinkimai saugomi tik jūsų telefone.

---

## Kaip įkelti į GitHub Pages (beta testui)

1. Prisijunkite prie [github.com](https://github.com) ir spauskite **New repository**.
2. Pavadinimas, pvz. `nemokamas-maistas`. Pasirinkite **Public**. Spauskite **Create repository**.
3. Spauskite **uploading an existing file**.
4. Išarchyvuokite ZIP failą kompiuteryje ir į langą **nutempkite visus failus ir aplanką `fonts`** (ne patį ZIP).
   - Aplankas `.github` ir failas `.nojekyll` gali būti paslėpti. Jei jų nematote, nieko baisaus — programėlė veiks ir be jų. Juos galite įkelti vėliau.
5. Spauskite **Commit changes**.
6. Eikite į **Settings → Pages**. Prie **Branch** pasirinkite `main` ir `/ (root)`, spauskite **Save**.
7. Po 1–2 minučių programėlė bus adresu:
   `https://JŪSŲ-VARDAS.github.io/nemokamas-maistas/`

Viršuje bus ženklelis **BETA**. QR kodas ir nuorodos automatiškai rodys šį GitHub adresą.

## Kaip atnaujinti

Kai programėlė pasikeičia, įkelkite naujus `index.html` ir `pilna.html` (abu kartu!) per **Add file → Upload files**. Seni failai bus pakeisti. Jei atsiranda naujų failų (pvz. `sw.js`, `manifest.webmanifest`, ikonos), įkelkite ir juos.

## Beta testuotojams

Žr. [BETA-TESTAS.md](BETA-TESTAS.md). Klaidas ir neteisingą informaciją praneškite per **Issues** skiltį.

---

## Duomenų šaltiniai

- Vietos, adresai ir darbo laikas: organizacijų svetainės, maistobankas.lt, lrvalstybe.lt, 1551.lt, savivaldybių ir LRT pranešimai (surinkta 2026-12)
- Tikslios koordinatės: Registrų centro adresų registras
- Gatvės ir maršrutai: © Registrų centras, [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/), supaprastinta
- Lietuvos žemėlapis (apskričių ribos): © Registrų centras, [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/), nupieštas iš atvirų duomenų
- Šriftai: Barlow, Barlow Condensed (SIL Open Font License)

**Svarbu:** darbo laikas gali keistis. Jei galite, paskambinkite prieš eidami.

---

## English

**Free food in Lithuania** is a free, offline-capable web app for homeless and low-income people. It shows the nearest free meal, what's open right now, walking routes with arrows, whether you'll arrive before closing time, and a weekly timetable. Available in Lithuanian, English, Russian and Ukrainian. No tracking, no data leaves the phone.

**Deploy:** create a public repository, upload all files (including the `fonts` folder), then go to *Settings → Pages* and choose branch `main`, folder `/ (root)`. The app will be live at `https://YOUR-NAME.github.io/REPO-NAME/`.

**Made by** Justas Sveikackas, 2026, with help from the AI assistant Claude (Anthropic).
