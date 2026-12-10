# Smart OCR Analyzer

Smart OCR Analyzer je webová aplikace pro rozpoznávání textu z obrázků.
Uživatel může nahrát dokument nebo účtenku, zobrazit výsledek OCR a později
se vrátit k historii analýz.

## Funkce

- Nahrání a validace obrázku JPG nebo PNG.
- Rozpoznání textu v češtině pomocí modelu PP-OCRv6 medium.
- Uložení úplného rozpoznaného textu a jednotlivých textových oblastí včetně
  confidence a souřadnic.
- Historie analýz, detail výsledku a zobrazení původního obrázku.
- Mazání analýzy a jejího souboru.

## Architektura

PHP je hlavní vstupní bod a koordinátor aplikace. Twig vykresluje stránky,
centrální JavaScript komunikuje s PHP API pomocí Fetch API a PHP zajišťuje
validaci a ukládání obrázků i přístup k PostgreSQL přes Dibi.

Při zpracování obrázku PHP volá interní Python OCR službu přes HTTP.
FastAPI načítá OCR model při startu a vrací rozpoznaný text, textové oblasti,
confidence a souřadnice. Python služba nepřistupuje přímo k databázi.

Tok požadavku:

```text
Twig → JavaScript Fetch → PHP Action Router → PHP Engine
     → Services / Repository → Python OCR API
     → PostgreSQL → JSON → Frontend
```

## Technologie

- PHP 8.5, Composer, Twig, Dibi a PostgreSQL.
- Python 3.11, FastAPI, PaddlePaddle a PaddleOCR.
- OCR jazyk: čeština (`cs`); model: `PP-OCRv6_medium`.

## Hlavní části projektu

- `public/` — PHP vstupní bod a statické soubory.
- `src/` — controllery, Action Router, Engines, Services, Repository a databázová vrstva.
- `templates/` — Twig šablony.
- `ocr_reader/` — interní FastAPI služba a její testy.
- `migrations/` — databázové migrace.
- `docs/api.md` — popis HTTP API.

Podrobnější mapu komponent obsahuje [structure.md](structure.md).
Kontrakt API popisuje [dokumentace API](docs/api.md).
