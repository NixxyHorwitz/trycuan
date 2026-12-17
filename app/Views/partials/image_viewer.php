<?php /** Penampil gambar layar penuh untuk elemen [data-ex] di dalam [data-ex-group]. Cukup satu per halaman. */ ?>
<dialog class="ex-view" id="ex-view" aria-label="Lihat gambar">
  <figure>
    <img alt="">
    <figcaption></figcaption>
  </figure>
  <button class="ex-close" type="button" data-close aria-label="Tutup"><?= icon('close') ?></button>
  <button class="ex-nav prev" type="button" data-ex-step="-1" aria-label="Sebelumnya"><?= icon('back') ?></button>
  <button class="ex-nav next" type="button" data-ex-step="1" aria-label="Berikutnya"><?= icon('arrow') ?></button>
  <span class="ex-count" aria-live="polite"></span>
</dialog>
