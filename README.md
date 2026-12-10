# Smart OCR Analyzer

Webová aplikace pro nahrání obrázku, rozpoznání textu pomocí PaddleOCR a uložení výsledků do PostgreSQL.

## Architektura

- `backend/` – PHP REST API a webová aplikace; databázový přístup přes Dibi.
- `ai-service/` – samostatná Python služba s FastAPI a PaddleOCR.
- `docs/` – dokumentace API.

PHP a Python služba spolu komunikují přes HTTP. Python služba nemá přímý přístup k databázi.

## Požadavky

- PHP 8.5 s rozšířením pro PostgreSQL (`pgsql`) a Composerem.
- PostgreSQL.
- Python 3.11 nebo 3.12 pro OCR službu.
- Pro pohodlné spuštění také PowerShell.

Python OCR prostředí bylo ověřeno na Pythonu 3.11.9, PaddlePaddle 3.4.0 a PaddleOCR 3.8.0 s CPU. Používá PP-OCRv6 medium; pro češtinu se nastavuje jazyk `cs` (viz [oficiální přehled OCR pipeline a jazyků](https://www.paddleocr.ai/latest/en/version3.x/pipeline_usage/OCR.html)). OCR model se načítá jednou při startu Python služby. První start může stáhnout modelové soubory.

## Instalace a konfigurace

1. Vytvořte PostgreSQL databázi `smart_ocr_analyzer`.
2. Zkopírujte `backend/.env.example` do `backend/.env`.
3. Zkopírujte `ai-service/.env.example` do `ai-service/.env`.
4. V obou souborech nastavte stejnou náhodnou hodnotu `AI_API_KEY`; v `backend/.env` také nastavte PostgreSQL přístupové údaje.
5. Nainstalujte PHP závislosti a vytvořte databázové tabulky:

   ```powershell
   Set-Location backend
   composer install
   psql -h 127.0.0.1 -U postgres -d smart_ocr_analyzer -f migrations\001_create_ocr_tables.sql
   ```

6. Vytvořte Python prostředí a nainstalujte CPU variantu PaddlePaddle a OCR službu:

   ```powershell
   Set-Location ai-service
   py -3.11 -m venv .venv
   .\.venv\Scripts\Activate.ps1
   python -m pip install --upgrade pip
   python -m pip install "paddlepaddle>=3.0,<4" -i https://www.paddlepaddle.org.cn/packages/stable/cpu/
   python -m pip install -r requirements.txt
   ```

## Spuštění

Spusťte dva terminály z kořenového adresáře projektu.

Python OCR service:

```powershell
Set-Location ai-service
.\.venv\Scripts\Activate.ps1
uvicorn app.main:app --reload --host 127.0.0.1 --port 8001
```

PHP web a API:

```powershell
Set-Location backend
php -S localhost:8000 -t public public\router.php
```

Web aplikace je na `http://localhost:8000`; kontrola AI služby na `http://127.0.0.1:8001/health` a její Swagger UI na `http://127.0.0.1:8001/docs`.

PHP upload limit je 10 MB. Pokud výchozí `php.ini` nastavuje nižší `upload_max_filesize` nebo `post_max_size`, spusťte vývojový server s limity alespoň 11 MB a 12 MB:

```powershell
php -d upload_max_filesize=11M -d post_max_size=12M -S localhost:8000 -t public public\router.php
```

## Testy

```powershell
Set-Location ai-service
.\.venv\Scripts\Activate.ps1
python -m pytest
```

Testy Python služby pokrývají normalizaci OCR výstupu, zachování české diakritiky, čtyřbodové souřadnice, prázdný výsledek, health endpoint, API klíč a nepodporované/neplatné obrázky. K provozu PHP části je nutný Composer, PHP rozšíření `pgsql` a spuštěný PostgreSQL.

PHP REST endpointy a ukázky odpovědí jsou popsány v [docs/api.md](docs/api.md).
