<!doctype html>
<html lang="id" data-theme="<?= theme() ?>" data-accent="<?= e(setting('accent')) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="<?= theme() === 'dark' ? '#0F0F12' : '#F6F6F7' ?>">
  <meta name="application-name" content="<?= e(setting('site_name')) ?>">
  <meta name="apple-mobile-web-app-title" content="<?= e(setting('site_name')) ?>">
  <meta name="format-detection" content="telephone=no">
  <meta name="turbo-cache-control" content="<?= !empty($noCache) ? 'no-cache' : 'no-preview' ?>">
  <title><?= e(App\Services\Seo::title($title)) ?></title>
<?= App\Services\Seo::tags($title, $seo ?? null) ?>
  <?php if ($customLogo = App\Services\SiteImage::url(setting('site_logo'))): ?><link rel="icon" href="<?= e($customLogo) ?>"><?php else: ?>
  <link rel="icon" href="/favicon.ico" sizes="48x48">
  <link rel="icon" href="<?= e(asset('favicon.svg')) ?>" type="image/svg+xml">
  <link rel="icon" href="<?= e(asset('icon-48.png')) ?>" type="image/png" sizes="48x48"><?php endif ?>
  <link rel="apple-touch-icon" href="<?= e(asset('apple-touch-icon.png')) ?>">
  <link rel="manifest" href="/site.webmanifest">
  <?php foreach ([400, 500, 600] as $weight): ?><link rel="preload" href="/assets/build/font-poppins-latin-<?= $weight ?>-normal.woff2" as="font" type="font/woff2" crossorigin>
  <?php endforeach ?>
  <link rel="stylesheet" href="<?= e(asset('build/app.css')) ?>">
  <?php if (empty($plain)): ?><script type="module" src="<?= e(asset('build/app.js')) ?>" data-turbo-track="reload"></script><?php endif ?>
</head>
