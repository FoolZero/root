<?php
/**
 * Bowling Athletes 2.0: forum content partial.
 * Include this file INSIDE the existing site's main content area, after its shared header/navigation.
 * Example: require __DIR__ . '/forum-embed.php';
 */
?>
<section class="ba-forum-section" aria-labelledby="ba-forum-heading">
  <div class="ba-forum-heading">
    <h1 id="ba-forum-heading">BAF - the Bowling Athletes Forum</h1>
    <a class="ba-forum-open" href="https://forum.bowlingathletes.nl/" target="_blank" rel="noopener noreferrer">Forum openen in nieuw tabblad</a>
  </div>
  <p class="ba-forum-note">Het forum wordt hieronder weergegeven. Werkt de weergave niet? Open het forum via de knop hierboven.</p>
  <iframe
    class="ba-forum-frame"
    src="https://forum.bowlingathletes.nl/"
    title="BAF - the Bowling Athletes Forum"
    loading="lazy"
    referrerpolicy="strict-origin-when-cross-origin"
    allow="fullscreen"
  ></iframe>
</section>
<style>
.ba-forum-section{width:100%;max-width:100%;min-width:0;margin:0 auto;padding:1rem 0;color:inherit}
.ba-forum-heading{display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap}
.ba-forum-heading h1{font-size:clamp(1.2rem,2.5vw,1.8rem);margin:.2rem 0}
.ba-forum-open{display:inline-block;padding:.65rem 1rem;border-radius:.55rem;background:#146f78;color:#fff!important;text-decoration:none;font-weight:700}
.ba-forum-open:hover,.ba-forum-open:focus-visible{background:#0b5862;color:#fff!important}
.ba-forum-note{margin:.6rem 0 1rem}
.ba-forum-frame{display:block;width:100%;height:max(680px,calc(100vh - 210px));border:1px solid #36576a;border-radius:.65rem;background:#10283b}
@media(max-width:600px){.ba-forum-section{padding:.5rem 0}.ba-forum-frame{height:calc(100dvh - 160px);min-height:520px;border-radius:.35rem}}
</style>
