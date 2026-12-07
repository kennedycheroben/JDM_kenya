# JDM Kenya Video Library

The video library stores YouTube references only. It does not upload video files. Administrators manage videos at `/video-admin`; the public library is at `/videos`, with permanent pages at `/videos/{slug}`.

## Database setup

Apply `database/migrations/20261207_video_library.sql` to the JDM MySQL database after taking the normal database backup. The migration creates the categories and video tables and seeds the suggested categories. It is additive and does not alter existing tables. Do not apply it automatically from a public page or during deployment without the usual database change authorization.

Rollback, if required, removes video records and categories permanently:

```sql
DROP TABLE IF EXISTS videos;
DROP TABLE IF EXISTS video_categories;
```

## Deployment

Deploy the new PHP files, the homepage and admin navigation additions, and the `/videos` and `/video-admin` rewrite rules together. Confirm that Apache `mod_rewrite` is enabled and `SITE_URL` is configured with the canonical JDM HTTPS origin. No YouTube API key or additional package is required.

## View counting

The count is JDM recorded video page views, not YouTube plays. A published page visit counts once per video per browser session within a 30 minute window. Obvious crawlers, previews, monitors, and requests without a user agent are skipped. No IP addresses are stored.
