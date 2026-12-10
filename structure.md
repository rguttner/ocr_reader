# Struktura a architektura Smart OCR Analyzer

Tento soubor popisuje aktuální části aplikace a jejich odpovědnosti.

## Struktura projektu

```text
OCR_reader/
├── .gitignore
├── README.md
├── structure.md
├── composer.json
├── composer.lock
├── .env.example
├── docs/
│   └── api.md
├── migrations/
│   └── 001_create_ocr_tables.sql
├── public/
│   ├── index.php
│   ├── router.php
│   └── assets/
│       ├── css/app.css
│       ├── images/
│       │   └── .gitkeep
│       └── js/app.js
├── src/
│   ├── Controllers/
│   │   ├── ApiController.php
│   │   └── OcrController.php
│   ├── Database/
│   │   └── Database.php
│   ├── Engine/
│   │   ├── AnalysisDeletionException.php
│   │   ├── AnalysisEngine.php
│   │   ├── OcrProcessingException.php
│   │   └── OcrWorkflow.php
│   ├── Http/
│   │   └── JsonResponder.php
│   ├── Repositories/
│   │   └── OcrRepository.php
│   ├── Routing/
│   │   └── ActionRouter.php
│   └── Services/
│       ├── ImageUploadService.php
│       ├── PythonApiService.php
│       └── UploadException.php
├── templates/
│   ├── dashboard.twig
│   ├── detail.twig
│   ├── error.twig
│   ├── history.twig
│   ├── layout.twig
│   └── upload.twig
├── uploads/
│   └── .gitkeep
└── ocr_reader/
    ├── .env.example
    ├── requirements.txt
    ├── app/
    │   ├── __init__.py
    │   ├── config.py
    │   ├── main.py
    │   ├── ocr_engine.py
    │   └── schemas.py
    ├── models/
    │   └── .gitkeep
    └── tests/
        └── test_ocr.py
```

## Tok zpracování

1. PHP vykreslí stránku pomocí Twig a načte centrální JavaScript.
2. JavaScript odešle obrázek pomocí Fetch API do `POST /api/ocr`.
3. `ActionRouter` předá požadavek `ApiControlleru`; `OcrWorkflow` koordinuje
   validaci a zpracování analýzy.
4. `ImageUploadService` ověří a uloží obrázek. `OcrRepository` přes Dibi
   vytvoří a aktualizuje záznamy v PostgreSQL.
5. `PythonApiService` předá obrázek internímu FastAPI endpointu `POST /ocr`.
   Python služba při startu jednou inicializuje PaddleOCR a vrátí rozpoznaný
   text včetně jednotlivých oblastí, confidence a souřadnic.
6. PHP vrátí JSON odpověď; frontend zobrazí detail analýzy.

PHP zůstává hlavním vstupním bodem a jedinou částí aplikace, která přistupuje
k PostgreSQL. Python je interní OCR služba a databázi přímo nepoužívá.

## Odpovědnosti komponent

- `public/index.php` — vytvoří závislosti a spustí Action Router.
- `public/router.php` — předává požadavky PHP front controlleru a obsluhuje
  statické soubory při použití vestavěného PHP serveru.
- `src/Routing/ActionRouter.php` — mapuje HTTP cesty na pojmenované akce;
  neobsahuje OCR workflow ani SQL.
- `src/Controllers/ApiController.php` — převádí HTTP vstupy a výstupy API.
- `src/Controllers/OcrController.php` — připravuje data pro Twig stránky.
- `src/Engine/OcrWorkflow.php` — koordinuje upload, OCR požadavek a stav analýzy.
- `src/Engine/AnalysisEngine.php` — koordinuje historii, detail, obrázky
  a mazání analýz.
- `src/Services/` — validace a ukládání obrázků, komunikace s OCR API.
- `src/Repositories/OcrRepository.php` — veškeré SQL dotazy přes Dibi.
- `ocr_reader/app/main.py` — FastAPI endpointy, autentizace a validace OCR požadavků.
- `ocr_reader/app/ocr_engine.py` — inicializace PaddleOCR a normalizace výsledků.
- `ocr_reader/app/schemas.py` — schémata odpovědí OCR API.

## Databáze a API

Migrace `migrations/001_create_ocr_tables.sql` vytváří tabulky
`ocr_analyses` a `ocr_text_blocks`. Bloky odkazují na analýzu přes
`analysis_id`; pořadí výsledků, confidence a souřadnice se ukládají spolu
se záznamy.

Veřejné PHP API zachovává endpointy pro upload, historii, detail analýzy,
obrázek a mazání. Jejich kontrakt je popsán v [docs/api.md](docs/api.md).
Python API je interní a slouží PHP aplikaci pro OCR zpracování.
