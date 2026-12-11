# Vercel with TiDB Cloud Starter/Essential

The app automatically uses the bundled ISRG Root X1 certificate when `DB_HOST` ends in `.tidbcloud.com`. This lets PDO verify TiDB Cloud's TLS certificate without a machine-specific CA path. The public root certificate is from [Let's Encrypt](https://letsencrypt.org/certs/isrgrootx1.pem), as recommended in the [TiDB Cloud TLS guide](https://docs.pingcap.com/tidbcloud/secure-connections-to-serverless-clusters).

In Vercel, configure these Production environment variables:

| Variable | Value |
|---|---|
| `DB_HOST` | TiDB Cloud host from the Connect dialog |
| `DB_PORT` | `4000` |
| `DB_NAME` | `dasw` |
| `DB_USER` | TiDB database username |
| `DB_PASS` | The current TiDB password; enter it only in Vercel |
| `DB_SSL_MODE` | `REQUIRED` |

Leave `DB_SSL_CA` unset to use the bundled certificate. If you set it explicitly, it must be a readable path to a PEM CA file in the deployed runtime. A missing or unreadable configured CA path causes the database connection to fail instead of silently continuing without that CA.

Redeploy after changing environment variables. Before switching production traffic, verify login and important read/write actions against the TiDB database. Keep the previous database available until those checks pass.