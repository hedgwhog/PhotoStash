## PhotoStash

### Requirements

- PHP 8.0 or newer (tested with 8.5)
- PHP extensions: `pdo_sqlite`, `fileinfo`, `mbstring`. Optional: `exif`

## Run locally

```sh
cd /path/to/your/local/folder
php -S localhost:8000 -d upload_max_filesize=512M -d post_max_size=520M
```

Open http://localhost:8000 and sign up. The `-d` options allow larger uploads, since PHP standard limit is small.

The camera only works on `https://` or `localhost`.

## Your data

Everything is stored **outside** the project folder in `../photostash-data/`:

- `photostash.db`: the database (account)
- `media_storage/0001 (username)/`: storage for the content per user.

Back up `../photostash-data/` to back up PhotoStash. Delete it to start fresh. Never put it inside a public web folder.