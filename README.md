# Smart OCR Analyzer

Webová aplikace pro rozpoznávání textu z obrázků. Aplikace běží výhradně v Ubuntu pod WSL 2; Windows se používá pouze pro VS Code Remote - WSL, Claude Code a webový prohlížeč.

## Struktura

- `public/` – PHP vstupní bod a statické soubory včetně JavaScriptu a CSS.
- `src/` – PHP controllery, Action Router, Engines, Services a Repository.
- `templates/` – Twig šablony.
- `migrations/` – SQL migrace PostgreSQL.
- `uploads/` – soukromé nahrané obrázky; obsah není verzovaný.
- `ocr_reader/` – interní FastAPI služba, její testy a Python prostředí.
- `docs/` – dokumentace API.
- `composer.json` a `composer.lock` – PHP závislosti.

PHP backend komunikuje s OCR službou přes `http://127.0.0.1:8001`. OCR služba nemá přímý přístup do databáze. PHP API je dostupné na `http://127.0.0.1:8000`.

Ověřená OCR konfigurace: Python 3.11.18, PaddlePaddle 3.4.0 CPU, PaddleOCR 3.8.0, čeština `cs` a model `PP-OCRv6_medium`. Modely `PP-OCRv6_medium_det` a `PP-OCRv6_medium_rec` se načtou jednou při startu služby. První start je stáhne do uživatelské cache. V tomto WSL prostředí musí být `PADDLE_PDX_ENABLE_MKLDNN_BYDEFAULT=0`; výchozí oneDNN režim při inferenci selhával.

## Požadavky a instalace nástrojů

Použijte Ubuntu 22.04 pod WSL 2. Systémový Python nenahrazujte.

### PHP 8.5 a PostgreSQL

Pokud balíčky PHP 8.5 nejsou dostupné, nejprve přidejte PPA `ondrej/php` (zdroj balíčků PHP), aktualizujte seznam balíčků a nainstalujte CLI, PostgreSQL ovladač a potřebná rozšíření. `postgresql` instaluje server; `libgomp1` je nativní CPU knihovna vyžadovaná PaddlePaddle.

```bash
sudo apt install -y software-properties-common
sudo add-apt-repository ppa:ondrej/php
sudo apt update
sudo apt install -y php8.5-cli php8.5-curl php8.5-mbstring php8.5-pgsql php8.5-xml php8.5-zip postgresql libgomp1
```

`sudo apt install` přidává systémové balíčky. Přidání PPA zpřístupní PHP 8.5 pro Ubuntu 22.04. V aktuálním ověřeném WSL prostředí už jsou PHP 8.5.13, požadovaná rozšíření, PostgreSQL 14 a `libgomp1` nainstalované.

Ověřte:

```bash
php -v
php -m
composer --version
pg_lsclusters
pg_isready -h 127.0.0.1 -p 5432
```

Composer 2.11.3 je v tomto prostředí nainstalován v `/usr/local/bin/composer`. Nepoužívejte balíček `composer` z Ubuntu 22.04, jeho repozitář nabízí starší verzi. Pokud Composer 2.11.3 chybí, stáhněte a ověřte instalátor podle jeho SHA-384 podpisu:

```bash
curl -fsSLo composer-setup.php https://getcomposer.org/installer
EXPECTED_CHECKSUM="$(curl -fsSL https://composer.github.io/installer.sig)"
ACTUAL_CHECKSUM="$(php -r "echo hash_file('sha384', 'composer-setup.php');")"
if [ "$EXPECTED_CHECKSUM" != "$ACTUAL_CHECKSUM" ]; then
  echo "Composer installer checksum mismatch" >&2
  rm -- composer-setup.php
  exit 1
fi
sudo php composer-setup.php --version=2.11.3 --install-dir=/usr/local/bin --filename=composer
rm -- composer-setup.php
```

`sudo php composer-setup.php` instaluje ověřený spustitelný soubor do `/usr/local/bin`; předchozí příkaz porovnává kontrolní součet s hodnotou z oficiálního serveru. Další informace jsou v [oficiálním návodu Composeru](https://getcomposer.org/download/).

### Python 3.11 přes uv

Nainstalujte `uv` pro svého WSL uživatele a přidejte jeho složku do aktuálního shellu:

```bash
curl -LsSf https://astral.sh/uv/install.sh | sh
export PATH="$HOME/.local/bin:$PATH"
uv --version
uv python install 3.11
uv python find 3.11
```

`uv` instaluje vlastní stabilní Python 3.11 vedle systémového Pythonu. Vytvořte projektové Linuxové prostředí a nainstalujte závislosti podle existujícího `requirements.txt`:

```bash
cd ~/projects/OCR_reader
uv venv --seed --python 3.11 ocr_reader/.venv-wsl
uv pip install \
  --python ocr_reader/.venv-wsl/bin/python \
  --find-links https://www.paddlepaddle.org.cn/packages/stable/cpu/paddlepaddle/ \
  -r ocr_reader/requirements.txt \
  paddlepaddle==3.4.0
```

Přídavné omezení `paddlepaddle==3.4.0` vybírá CPU wheel z oficiálního indexu Paddle; ostatní závislosti zůstávají určeny souborem `requirements.txt`. `.venv-wsl` je v `.gitignore`. Nekopírujte ani nepoužívejte Windows `.venv`.

## Konfigurace `.env`

Pokud lokální soubory ještě neexistují, zkopírujte šablony. Příkaz `test` brání přepsání existujících přihlašovacích údajů:

```bash
cd ~/projects/OCR_reader
test -f .env || cp .env.example .env
test -f ocr_reader/.env || cp ocr_reader/.env.example ocr_reader/.env
chmod 600 .env ocr_reader/.env
```

V kořenovém `.env` nastavte existující PostgreSQL aplikační účet, jeho heslo a `AI_API_KEY`. V `ocr_reader/.env` nastavte stejný `AI_API_KEY`. Klíč můžete vytvořit lokálně například příkazem `openssl rand -hex 32`; jeho výstup vložte do obou souborů. Nepoužívejte šablonovou hodnotu jako skutečný klíč a neposílejte heslo/API klíč do Git.

Kořenový `.env` má používat `DB_HOST=127.0.0.1`, `DB_PORT=5432`, `DB_NAME=smart_ocr_analyzer` a `PYTHON_API_URL=http://127.0.0.1:8001`. `ocr_reader/.env` musí zachovat `OCR_LANG=cs`, `OCR_MODEL_NAME=PP-OCRv6_medium` a `PADDLE_PDX_ENABLE_MKLDNN_BYDEFAULT=0`. `.env` soubory jsou ignorované Gitem a doporučená oprávnění jsou `0600`.

## PostgreSQL

Spusťte službu a ověřte dostupnost clusteru:

```bash
sudo systemctl start postgresql
pg_lsclusters
pg_isready -h 127.0.0.1 -p 5432
```

`systemctl start` spustí již nainstalovaný server; databáze ani role se tím nevytvářejí. Připojte se existujícím aplikačním účtem a zkontrolujte tabulky:

```bash
read -r -p "Existující PostgreSQL aplikační uživatel: " DB_USER
psql -h 127.0.0.1 -p 5432 -U "$DB_USER" -d smart_ocr_analyzer -W -c '\dt'
```

Heslo zadávejte do interaktivní výzvy; nedávejte ho do příkazové řádky. Pokud chybí tabulky `ocr_analyses` nebo `ocr_text_blocks`, nejprve zkontrolujte [migraci 001](migrations/001_create_ocr_tables.sql). Migrace vytváří dvě tabulky a indexy; spusťte ji pouze po potvrzení a na správné databázi:

```bash
cd ~/projects/OCR_reader
read -r -p "Existující PostgreSQL aplikační uživatel: " DB_USER
psql -h 127.0.0.1 -p 5432 -U "$DB_USER" -d smart_ocr_analyzer -W -f migrations/001_create_ocr_tables.sql
```

## Instalace PHP závislostí

`composer install` respektuje `composer.lock`; nepoužívejte `composer update`.

```bash
cd ~/projects/OCR_reader
composer install
composer check-platform-reqs
```

## Spuštění a zastavení

Spusťte PostgreSQL podle předchozí části, pak otevřete dva WSL terminály. OCR model se při startu služby načte jednou, proto nepoužívejte `uvicorn --reload`.

Terminál 1 – OCR API:

```bash
cd ~/projects/OCR_reader/ocr_reader
source .venv-wsl/bin/activate
python -m uvicorn app.main:app --host 127.0.0.1 --port 8001
```

Terminál 2 – PHP web a API:

```bash
cd ~/projects/OCR_reader
php -d upload_max_filesize=11M -d post_max_size=12M -S 127.0.0.1:8000 -t public public/router.php
```

Zastavte každou vývojovou službu klávesami `Ctrl+C` v jejím terminálu. PostgreSQL zastavujte pouze pokud ho nepotřebují jiné WSL aplikace:

```bash
sudo systemctl stop postgresql
```

`systemctl stop` zastaví PostgreSQL server, nemaže však databázi ani její data.

## Ověření a testy

V dalším WSL terminálu ověřte oba API:

```bash
curl -fsS http://127.0.0.1:8001/health
curl -fsS http://127.0.0.1:8000/api/analyses
```

Testy Python služby spusťte z adresáře `ocr_reader`:

```bash
cd ~/projects/OCR_reader/ocr_reader
.venv-wsl/bin/python -m pytest -q tests
```

OCR upload přes PHP API:

```bash
curl -X POST -F "file=@/cesta/k/obrazku.png" http://127.0.0.1:8000/api/ocr
```

Úspěšný upload vytvoří záznam v databázi a uloží obrázek do `uploads/`. Testujte s vědomím, že záznam je trvalý; nemažte existující data.

Podrobnosti endpointů jsou v [docs/api.md](docs/api.md).

## VS Code a Claude Code

Otevřete Ubuntu terminál WSL a spusťte:

```bash
code ~/projects/OCR_reader
```

VS Code musí otevřít projekt přes rozšíření Remote - WSL. Claude Code spusťte v terminálu WSL nebo používejte jeho rozšíření připojené k tomuto WSL workspace. Neotevírejte projekt z cesty `/mnt/c/...`; zdrojové soubory a virtuální prostředí musí zůstat v Linuxovém souborovém systému.
