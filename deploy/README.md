# Deploying docs.luany.dev

The site runs in one container (FrankenPHP: Caddy + PHP). It listens on
`127.0.0.1:8090`; a reverse proxy in front terminates TLS. The documentation
is a plain checkout of [luany-ecosystem/docs](https://github.com/luany-ecosystem/docs)
mounted read-only: publishing new docs is a `git pull`, with no rebuild and no restart.

```
internet ──443──▶ reverse proxy (TLS) ──▶ 127.0.0.1:8090 ▶ docs container ──reads──▶ /srv/luany/docs (git checkout)
```

## First install

```bash
sudo mkdir -p /srv/luany && sudo chown "$USER" /srv/luany && cd /srv/luany
git clone https://github.com/luany-ecosystem/docs.luany.dev.git site
git clone https://github.com/luany-ecosystem/docs.git docs

cd site/deploy
cp .env.example .env            # set APP_URL to the real domain
docker compose up -d --build
docker compose exec docs php bin/refresh-releases.php   # fill /changelog
curl -sI http://127.0.0.1:8090/en | head -1           # HTTP/1.1 200 OK
```

Then point the domain's DNS (A/AAAA records) at the server and add the site to the reverse proxy (below).

## Reverse proxy

Whatever already owns ports 80/443 on the server forwards the domain to `127.0.0.1:8090`
and keeps the `Host` header.

**Caddy on the host:**

```caddyfile
docs.luany.dev {
	reverse_proxy 127.0.0.1:8090
}
```

**Caddy in another Docker stack** (its container cannot reach the host's 127.0.0.1): publish the
docs on the Docker bridge instead (`DOCS_BIND=172.17.0.1` in `deploy/.env`), give the
proxy container `extra_hosts: ["host.docker.internal:host-gateway"]`, and use
`reverse_proxy host.docker.internal:8090`.

**nginx on the host:**

```nginx
server {
    server_name docs.luany.dev;
    location / {
        proxy_pass http://127.0.0.1:8090;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
    # listen 443 ssl; ... (certbot --nginx)
}
```

## Keeping it current (cron)

```cron
*/5 * * * *  git -C /srv/luany/docs pull -q --ff-only
0 */6 * * *  cd /srv/luany/site/deploy && docker compose exec -T docs php bin/refresh-releases.php >/dev/null
```

The first line publishes merged documentation within five minutes. The second refreshes
`/changelog` from the GitHub releases. Set `DOCS_GITHUB_TOKEN` to a fine-grained token with no
permissions to lift the API limit from 60 to 5000 requests per hour; one refresh makes 10.

## Updating the site

```bash
cd /srv/luany/site && git pull --ff-only
cd deploy && docker compose up -d --build
```

Rendered pages and the releases cache survive in the `cache` volume. Compiled views are cleared
when the container starts.

## Checks after a deploy

```bash
curl -s https://docs.luany.dev/robots.txt
curl -s https://docs.luany.dev/sitemap.xml | head
curl -sI https://docs.luany.dev/ | grep -i location     # → /en or /pt
```
