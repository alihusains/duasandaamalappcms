# Duas and Aamal — App Database Structure

Final file: `dna_gu_final.sqlite` · content_version `2026-12-27-quran-final-media-v1` · language `gu`

## Home categories diagram

```text
Duas and Aamal (App)
│
├── 📖 Quran  [virtual branch: quran + quran_translations + media tables]
│   ├── Surah (114 surahs, 6236 ayat)
│   │   ├── Ayat: Arabic + Gujarati translation + transliteration
│   │   ├── Ayat notes / tafsir (247 notes)
│   │   ├── Search text (arabic_search, all ayat)
│   │   └── Audio per surah — Basit (114) + more reciters via media_collections
│   ├── Juz / Para (30)
│   │   ├── Audio — Alafasy (30/30)
│   │   └── Audio — juz-wise, creator TBD (27 distinct files / 30 juz, 3 duplicate URLs in sheet)
│   ├── Page (604 pages)
│   ├── Ruku (556 ruku)
│   ├── Sajda ayat (4: 32:15, 41:37, 53:62, 96:19)
│   └── Supplications / Duas  →  see Supplications category below
├── Ziyarat — ઝિયારત  [categories.id=118, 183 categories, 289 items, 47 media]
│   ├── ઝિયારત વારેસા  [1 categories, 1 items]
│   ├── ઝિયારતે આશુરા / અલકમા  [1 categories, 1 items]
│   ├── ઝિયારતે અમીનુલ્લાહ (હ. અલી અ. સ.)  [1 categories, 1 items]
│   ├── ઝિયારતે આલે યાસીન  [1 categories, 1 items]
│   ├── ઝિયારતે ચહારદા માઅસુમીન (અ.સ.)  [1 categories, 1 items]
│   ├── ઝિયારતે રસુલે ખુદા (સ.અ.) (શનીચર)  [1 categories, 1 items]
│   ├── ઝિયારતે હ.અલી (અ.સ.) (ઇતવાર)  [1 categories, 1 items]
│   ├── ઝિયારતે જ.ફાતેમા ઝહેરા (સ.અ.) (ઇતવાર)  [1 categories, 1 items]
│   ├── ઝિયારતે જ.ફાતેમા ઝહેરા (સ.અ.)  [1 categories, 1 items]
│   ├── ઝિયારતે ઇમામે હસન (અ.સ.) (પીર)  [1 categories, 1 items]
│   ├── ઝિયારતે ઇમામે હુસૈન (અ.સ.) (પીર)  [1 categories, 1 items]
│   ├── ઝિયારતે ઇમામે ઝયનુલ આબેદીન (અ.સ.) (મંગલ)  [1 categories, 1 items]
│   ├── ઝિયારતે ઇમામે બાકીર (અ.સ.) (મંગલ)  [1 categories, 1 items]
│   ├── ઝિયારતે ઇમામે જાફરે સાદીક (અ.સ.) (મંગલ)  [1 categories, 1 items]
│   ├── ઝિયારતે ઇમામે મુસ એ કાઝીમ (અ.સ.) (બુધ)  [1 categories, 1 items]
│   ├── ઝિયારતે ઇમામે રઝા (અ.સ.) (બુધ)  [1 categories, 1 items]
│   ├── ઝિયારતે ઇમામે મોહંમ્મદ તકી (અ.સ.) (બુધ)  [1 categories, 1 items]
│   ├── ઝિયારતે ઇમામે અલી નકી અ.સ.(બુધ)  [1 categories, 1 items]
│   ├── ઝિયારતે ઇમામે હસને અસકરી (અ.સ.) (ગુરુ)  [1 categories, 1 items]
│   ├── ઝિયારતે હુસૈન (અ.સ.) (શબે જુમા)  [1 categories, 1 items]
│   ├── ઝિયારતે ઇમામે ઝમાના (અ.ત.ફ.સ.) (ફજરની નમાજ પછી)  [1 categories, 1 items]
│   ├── ઝિયારત-દુઆ એ ફરજ હ.હુજજત (અ.ત.ફ.સ.)  [1 categories, 1 items]
│   ├── ઝિયારતે હ.અબ્બાસ (અ.સ.)*  [1 categories, 1 items]
│   ├── ઝિયારતે જનાબે ફાતેમા માસુમા એ કુમ (સ.અ.)  [1 categories, 1 items]
│   ├── ઝિયારતે કાસીમ ઇબને હસન (અ.સ.)  [1 categories, 1 items]
│   ├── ઝિયારતે જનાબે ઝયનબ (સ.અ.)  [1 categories, 1 items]
│   ├── ઝિયારતે જનાબે ઉમ્મે કુલસુમ (સ.અ.)  [1 categories, 1 items]
│   ├── ઝિયારતે જનાબે સકીના (સ.અ.)  [1 categories, 1 items]
│   ├── ઝિયારતે જનાબે ફાતેમા સુગરા સ.અ.  [1 categories, 1 items]
│   ├── ઝિયારતે જનાબે ખદીજતુલ કુબરા (સ.અ.)  [1 categories, 1 items]
│   ├── ઝિયારતે જનાબે ઉમ્મુલ બનીન (સ.અ.)  [1 categories, 1 items]
│   ├── ઝિયારતે જનાબે નરજીસ ખાતુન (સ.અ.)  [1 categories, 1 items]
│   ├── ઝિયારતે હ. અબુ તાલીબ (અ.સ.)  [1 categories, 1 items]
│   ├── ઝિયારતે જનાબે મુસ્લીમ (અ.સ.)  [1 categories, 1 items]
│   ├── ઝિયારતે ફરઝંદાને મુસ્લીમ (અ.સ.)  [1 categories, 1 items]
│   ├── ઝિયારતે હબીબ ઇબને મઝાહીર (અ.સ.)  [1 categories, 1 items]
│   ├── ઝિયારતે જવાદીયા  [1 categories, 1 items]
│   ├── ઝિયારતે જામેઆ સગીર  [1 categories, 1 items]
│   ├── ઝિયારતે જામેઆ કબીર  [1 categories, 1 items]
│   ├── ઝિયારતે હક્કિલ જદીદ  [1 categories, 1 items]
│   ├── ઝિયારતે ઇમામે હુજજત અ.ત.ફ.સ.*  [1 categories, 1 items]
│   ├── ઝિયારતે નાહિયા  [1 categories, 1 items]
│   ├── ઝિયારતે નાહિયા (શુહદા) (બીજી ઝિયારત)  [1 categories, 1 items]
│   ├── ઝિયારતે  અઈમ્માહ (અ.સ.)(જુમઆ)  [1 categories, 1 items]
│   ├── અઠવાડિયાની ઝિયારત  [8 categories, 9 items, 7 sub-categories]
│   ├── ઇરાન-ઝિયારત  [5 categories, 28 items, 4 sub-categories]
│   ├── નજફ-ઝિયારત  [23 categories, 48 items, 22 sub-categories]
│   ├── કરબલાની ઝિયારત  [19 categories, 25 items, 18 sub-categories]
│   ├── હીલલા ની ઝિયારત  [6 categories, 5 items, 5 sub-categories]
│   ├── કાઝમૈન ની ઝિયારત  [7 categories, 6 items, 6 sub-categories]
│   ├── બગદાદ ની ઝિયારત  [4 categories, 3 items, 3 sub-categories]
│   ├── મદાઇન ની ઝિયારત  [6 categories, 5 items, 5 sub-categories]
│   ├── બલદ ની ઝિયારત  [2 categories, 1 items, 1 sub-categories]
│   ├── સામર્રા ની ઝિયારત  [14 categories, 13 items, 13 sub-categories]
│   ├── સીરીયા ની ઝિયારત  [6 categories, 5 items, 5 sub-categories]
│   ├── હજ  [25 categories, 50 items, 24 sub-categories]
│   ├── મક્કા મદીનાની ઝિયારત  [5 categories, 39 items, 4 sub-categories]
│   ├── ઝિયારતે ઇસ્તેગાસાહ  [1 categories, 1 items]
│   ├── ઝિયારત વિદા એ માસુમીન (અ. સ.)  [1 categories, 1 items]
│   ├── ઝિયારતે ઇમામે મહેદી (અ. ત. ફ. સ.)  [1 categories, 1 items]
│   ├── ઝિયારતે જનાબે રૂકૈય્યા બિન્તુલ હુસૈન (સ.અ.)  [1 categories, 1 items]
│   ├── ઇમામઝાદા (અ. સ.) ની ઝિયારત  [1 categories, 1 items]
│   ├── આદાબે ઝિયારત  [1 categories, 1 items]
│   ├── ઝિયારતે અઇમ્માહ અ.સ.  [1 categories, 1 items]
│   └── ઝિયારતે અલી અસગર અ.સ.  [1 categories, 1 items]
├── Supplications (Duas) — દુઆઓ  [categories.id=195, 136 categories, 149 items, 42 media]
│   ├── અઠવાડિયાની દુઆ  [8 categories, 7 items, 7 sub-categories]
│   ├── તાઅકીબાત (દુઆ)  [13 categories, 20 items, 12 sub-categories]
│   ├── સફરની દુઆઓ  [4 categories, 3 items, 3 sub-categories]
│   ├── હદીસે કિસાઅ  [1 categories, 1 items]
│   ├── દુઆ એ તવસ્સુલ  [1 categories, 1 items]
│   ├── દુઆ એ અહદ  [1 categories, 1 items]
│   ├── દુઆ એ સબાહ  [1 categories, 1 items]
│   ├── દુઆ એ અલકમા  [1 categories, 1 items]
│   ├── દુઆ એ હુબ્બી  [1 categories, 1 items]
│   ├── દુઆ એ કન્ઝુલ અર્શ  [1 categories, 1 items]
│   ├── દુઆ એ કુમૈલ  [1 categories, 1 items]
│   ├── દુઆ એ નુદબા  [1 categories, 1 items]
│   ├── દુઆ એ સેમાત  [1 categories, 1 items]
│   ├── દુઆ એ મુજીર  [1 categories, 1 items]
│   ├── દુઆ એ માઆરિજ  [1 categories, 1 items]
│   ├── દુઆ એ યસ્તશીર  [1 categories, 1 items]
│   ├── દુઆ એ મશલુલ  [1 categories, 1 items]
│   ├── દુઆ એ અશરાત  [1 categories, 1 items]
│   ├── દુઆ એ કદાહ  [1 categories, 1 items]
│   ├── દુઆ એ અદીલહ  [1 categories, 1 items]
│   ├── દુઆ એ સનમય કુરયશ  [1 categories, 1 items]
│   ├── દુઆ એ સયફી સગીર(દુઆ એ કામુસ)  [1 categories, 1 items]
│   ├── દુઆ : હર મુશ્કિલાત વકત કી..  [1 categories, 1 items]
│   ├── દુઆ એ આલીય્યતુલ મઝામીન  [1 categories, 1 items]
│   ├── દુઆ એ ઇસ્તેગ્ફારે અસા  [1 categories, 1 items]
│   ├── દુઆ એ ઇસ્તેગાસહ  [1 categories, 1 items]
│   ├── સલવાત (દુરૂદ)  [10 categories, 23 items, 9 sub-categories]
│   ├── દુઆ એ જવશને સગીર  [3 categories, 2 items, 2 sub-categories]
│   ├── દુઆ એ જવશને કબીર  [3 categories, 2 items, 2 sub-categories]
│   ├── દુઅ‍ા એ તસ્બીહાત  [1 categories, 1 items]
│   ├── દુઆ એ સદ સુબ્હાન (દુઆએ સહીફા)  [1 categories, 1 items]
│   ├── દુઆ એ નુર  [1 categories, 1 items]
│   ├── દોઆ એ હોજોબ (એહતેજાબ)  [1 categories, 1 items]
│   ├── દોઆ એ તવબહ  [1 categories, 1 items]
│   ├── દુઆ એ કાફ  [1 categories, 1 items]
│   ├── અજબ મુનાજાત : હ.અલી (અ.સ.)  [1 categories, 1 items]
│   ├── દુઆ : ઇલાહી બે અખસ્સે શિફાતેકા...  [1 categories, 1 items]
│   ├── ગવહરે મકસુદ  [38 categories, 37 items, 37 sub-categories]
│   ├── દુઆ એ તીલાવતે કુરઆન  [1 categories, 1 items]
│   ├── કબ્રસ્તાન ની દુઆઓ  [1 categories, 1 items]
│   ├── દુઆ એ સબાસબ  [1 categories, 1 items]
│   ├── દુઆ શહમુલ લયલ  [1 categories, 1 items]
│   ├── દુઆ એ હરીક  [1 categories, 1 items]
│   ├── દુઆ એ ખતમે કુરઆન  [1 categories, 1 items]
│   ├── દુઆ એ રૂકઅતુલ જબીબ  [1 categories, 1 items]
│   ├── તસ્બીહે ઝહેરા સ.અ. પછીની દુઆ  [1 categories, 1 items]
│   ├── હિર્ઝ  [16 categories, 15 items, 15 sub-categories]
│   └── દુઆ એ ગન્ઝુલ અર્શ  [1 categories, 1 items]
├── Namaz — નમાઝ  [categories.id=283, 58 categories, 53 items, 0 media]
│   ├── નમાઝે ગોફયલા  [1 categories, 1 items]
│   ├── નમાઝે હદીય એ વાલેદયન  [1 categories, 1 items]
│   ├── નમાઝે હદીયે મય્યત  [1 categories, 1 items]
│   ├── નમાઝે જાઅફરે તૈયાર (અ. સ.)  [1 categories, 1 items]
│   ├── નમાઝે વહશત  [1 categories, 1 items]
│   ├── નમાઝે શબ  [1 categories, 1 items]
│   ├── નમાઝે હક્કે રદદે મઝાલીમ  [1 categories, 1 items]
│   ├── હર મહિનાની પહેલી તારીખની નમાઝ  [1 categories, 1 items]
│   ├── નમાઝે રસુલે ખુદા (સ.અ.વ.વ.)  [1 categories, 1 items]
│   ├── નમાઝે હ.અલી (અ.સ.)  [1 categories, 1 items]
│   ├── નમાઝે ફાતેમા ઝહેરા સ.અ.  [1 categories, 1 items]
│   ├── નમાઝે ઇમામે હસન (અ.સ.)  [1 categories, 1 items]
│   ├── નમાઝે ઇમામે હુસૈન (અ.સ.)  [1 categories, 1 items]
│   ├── નમાઝે ઇ.સજ્જાદ (અ.સ.)  [1 categories, 1 items]
│   ├── નમાઝે ઇ. બાકીર (અ.સ.)  [1 categories, 1 items]
│   ├── નમાઝે ઇ. સાદીક (અ.સ.)  [1 categories, 1 items]
│   ├── નમાઝે ઇ. મુસા કાઝીમ (અ.સ.)  [1 categories, 1 items]
│   ├── નમાઝે ઇ. રઝા (અ.સ.)  [1 categories, 1 items]
│   ├── નમાઝે ઇ.મોહંમ્મદ તકી (અ.સ.)  [1 categories, 1 items]
│   ├── નમાઝે ઇ.અલી નકી (અ.સ.)  [1 categories, 1 items]
│   ├── નમાઝે ઇ. હસન અસકરી (અ.સ.)  [1 categories, 1 items]
│   ├── નમાઝે ઈ.ઝમાના (અ.ત.ફ.સ.)  [1 categories, 1 items]
│   ├── નમાઝે ઇસ્તગ્ફાર  [1 categories, 2 items]
│   ├── નમાઝે હાજત  [13 categories, 12 items, 12 sub-categories]
│   ├── નમાઝે આયાત  [4 categories, 3 items, 3 sub-categories]
│   ├── હફતે કે દિનોં કી નમાઝ  [8 categories, 7 items, 7 sub-categories]
│   ├── નમાઝે શુક્ર  [1 categories, 1 items]
│   ├── નમાઝે ઇસ્તેગાસાહ  [4 categories, 3 items, 3 sub-categories]
│   ├── નમાઝે  શબે જુમ્મા  [1 categories, 1 items]
│   ├── નમાઝે રોઝે જુમ્મા  [1 categories, 0 items]
│   ├── નમાઝે  ઇઝાફ એ રિઝક  [1 categories, 1 items]
│   └── નમાઝે આફિયત(મા-બાપ/ઔલાદ કે લીયે)  [1 categories, 1 items]
├── Library — લાઇબ્રેરી  [categories.id=311, 258 categories, 287 items, 76 media]
│   ├── સહીફ એ સજ્જાદીયા  [94 categories, 93 items, 93 sub-categories]
│   ├── બિમારી અને તંદુરસ્તીની હદીસો  [3 categories, 2 items, 2 sub-categories]
│   ├── ખુતબા એ મીના  [2 categories, 1 items, 1 sub-categories]
│   ├── ગદીર  [15 categories, 14 items, 14 sub-categories]
│   ├── પંદર મુનાજાત(ઇ.સજ્જાદ અ.સ.)  [16 categories, 15 items, 15 sub-categories]
│   ├── નવીદે હયાત  [10 categories, 9 items, 9 sub-categories]
│   ├── રિસાલતુલ હુકુક  [12 categories, 52 items, 11 sub-categories]
│   ├── ઉસુલે કાફી  [24 categories, 23 items, 23 sub-categories]
│   ├── કુદરતી વનસ્પતિ અને તેના ફાયદા  [42 categories, 41 items, 41 sub-categories]
│   ├── તહઝીબે ઇસ્લામ  [20 categories, 19 items, 19 sub-categories]
│   ├── દર્દ અને દવા  [11 categories, 10 items, 10 sub-categories]
│   ├── કુરઆન-વિષલેષણ  [3 categories, 5 items, 2 sub-categories]
│   ├── ખુતબા એ ફદક  [2 categories, 1 items, 1 sub-categories]
│   └── ✒️ મીમ અલીફ મુંબઈ ની કલમે.....  [3 categories, 2 items, 2 sub-categories]
└── Aamal — આમાલ  [categories.id=1, 133 categories, 397 items, 31 media]
    ├── આમાલે શબે જુમઆ અને જુમઆ  [5 categories, 37 items, 4 sub-categories]
    ├── માહે મોહર્રમ  [9 categories, 23 items, 8 sub-categories]
    ├── માહે સફર  [8 categories, 8 items, 7 sub-categories]
    ├── માહે રબ્બીઉલ અવ્વલ  [4 categories, 7 items, 3 sub-categories]
    ├── માહે જમાદિયુલ અવ્વલ  [3 categories, 2 items, 2 sub-categories]
    ├── માહે જમાદિયુલ આખર  [6 categories, 5 items, 5 sub-categories]
    ├── માહે રજબ  [12 categories, 74 items, 11 sub-categories]
    ├── માહે શાબાન  [12 categories, 17 items, 11 sub-categories]
    ├── માહે શવ્વાલ  [8 categories, 9 items, 7 sub-categories]
    ├── માહે ઝિલકાદ  [6 categories, 5 items, 5 sub-categories]
    ├── માહે ઝિલહજ  [14 categories, 45 items, 13 sub-categories]
    ├── નવરોઝ ના આમાલ  [3 categories, 2 items, 2 sub-categories]
    ├── માહે રબ્બીઉલ આખર  [2 categories, 1 items, 1 sub-categories]
    ├── ફરીજ એ મૈય્યત  [10 categories, 41 items, 9 sub-categories]
    └── માહે રમઝાન  [30 categories, 121 items, 29 sub-categories]
```

Full 768-category tree with every sub-category: `categories-full-tree.txt`.

## Media (all content, many reciters/readers)

```text
media_creators ──< media_assets ──< media_files (quality variants, URL, size, checksum)
                      │
                      ├── media_links ──> category / item / quran_sura / quran_ayat / quran_juz / event
                      └── media_collections (one reciter's complete set) ──> media_packs (offline download)
  • Quran surah-wise — Basit: 114/114
  • Quran juz-wise — Alafasy: 30/30
  • Quran juz-wise — creator TBD: 27/30
  • Duas & Aamal category audio: 185/—
```

## Tables in final file

- `categories`: 768 rows
- `items`: 1175 rows
- `events`: 124 rows
- `languages`: 5 rows
- `legacy_bookmark_map`: 7396 rows
- `quran`: 6236 rows
- `quran_translations`: 6236 rows
- `media_creators`: 3 rows
- `media_assets`: 359 rows
- `media_files`: 359 rows
- `media_links`: 370 rows
- `media_collections`: 4 rows
- `media_collection_items`: 356 rows
- `media_packs`: 4 rows
- `media_pack_items`: 356 rows
- `db_meta`: 4 rows

Known open items: juz_audio_1 duplicate URLs for juz 7/14/20; ayatwise_audio only 1 cell in sheet; video column empty; category audio readers unknown; media file size/duration/checksum not probed yet.
