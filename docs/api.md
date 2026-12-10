# API

Základní URL PHP API je `http://localhost:8000`. Obrázky se validují a ukládají PHP backendem; OCR požadavek dále zpracovává interní FastAPI služba.

## `POST /api/ocr`

Nahraje obrázek jako `multipart/form-data` s polem `file`. Podporované jsou JPG/JPEG a PNG do 10 MB.

```powershell
curl.exe -X POST -F "file=@ucet.jpg" http://localhost:8000/api/ocr
```

Při úspěchu vrací HTTP 201:

```json
{
  "id": 12,
  "status": "completed",
  "full_text": "Restaurace U Mostu\nCelkem 485 Kč",
  "text_blocks": [
    {
      "text": "Celkem 485 Kč",
      "confidence": 0.95,
      "coordinates": [[50, 100], [200, 100], [200, 130], [50, 130]]
    }
  ]
}
```

## `GET /api/analyses`

Vrací stránkovaný seznam. Parametry `page` (výchozí 1) a `per_page` (výchozí 20, maximum 100) jsou volitelné.

```text
GET /api/analyses?page=1&per_page=20
```

## `GET /api/analyses/{id}`

Vrací metadata analýzy, rozpoznaný text a textové bloky včetně souřadnic.

## `GET /api/analyses/{id}/image`

Vrací soukromě uložený originální obrázek pro zobrazení v detailu. Soubory nejsou přímo vystavené ve webovém kořeni.

## `DELETE /api/analyses/{id}`

Smaže analýzu, její textové bloky a uložený obrázek.

## AI service

- `GET http://127.0.0.1:8001/health` – stav služby a načtení OCR modelu.
- `POST http://127.0.0.1:8001/ocr` – interní endpoint s multipart polem `file`; vyžaduje hlavičku `X-API-Key`.

OCR služba se standardně binduje pouze na `127.0.0.1`; pro požadavky `/ocr` se navíc ověřuje sdílený klíč z lokálních `.env` souborů.
