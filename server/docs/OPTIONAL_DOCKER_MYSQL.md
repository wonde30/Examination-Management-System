# Optional local MySQL container

This option replaces the native database installation only. Run PHP/Composer natively as in the main README. Docker Compose itself was not available in the preparation environment, so this optional route is supplied but not claimed as executed.

1. Install Docker Desktop/Engine and Compose.
2. Copy .env.example to .env. Set DB_USERNAME=wu_exam, a non-empty DB_PASSWORD, and add MYSQL_ROOT_PASSWORD with a separate local secret. Set DB_PORT=3306, or another available host port if a local MySQL instance already uses 3306. Keep DB_HOST=127.0.0.1.
3. From the server folder, run:

```bash
docker compose up -d db
docker compose ps
```

The official MySQL 8.4 image initializes the application database and its user on first creation of the named volume. Its user account is `wu_exam`@`%` inside the container; the exposed host port is restricted to 127.0.0.1. Do not also execute the main README's native CREATE USER example for this option.

4. Create the dedicated test database using the root client:

```bash
docker compose exec db mysql -u root -p
```

Enter MYSQL_ROOT_PASSWORD, then run:

```sql
CREATE DATABASE wu_examination_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON wu_examination_test.* TO 'wu_exam'@'%';
EXIT;
```

5. Continue with key generation, migrate, seed and exam:verify from the main README. Set .env.testing to the same exposed DB host/port and user/password, but database wu_examination_test.

The persistent volume keeps its original credentials after first initialization. Editing .env alone does not reset an already initialized MySQL user's password. Inspect and deliberately update credentials if needed; do not delete a volume containing data you need. The compose file is local-development infrastructure, not a production deployment manifest.
