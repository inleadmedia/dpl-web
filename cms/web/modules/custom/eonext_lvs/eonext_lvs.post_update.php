<?php

/**
 * @file
 * Post-update hooks for EO NEXT LVS.
 */

declare(strict_types=1);

/**
 * Rebuilds front page paragraphs (intro + newsletter subscription).
 */
function eonext_lvs_post_update_configure_front_page(): void {
  eonext_lvs_configure_front_page();
}

/**
 * Replaces Korsør footer with Livet ved Storebælt content from vedstorebaelt.dk.
 */
function eonext_lvs_post_update_footer_content(): string {
  eonext_lvs_apply_footer_content();
  return 'Footer content updated for Livet ved Storebælt.';
}

/**
 * Refreshes footer copy/markup for vedstorebaelt-style layout (email icon, social).
 */
function eonext_lvs_post_update_footer_live_layout(): string {
  eonext_lvs_apply_footer_content();
  return 'Footer markup and social links aligned with vedstorebaelt.slagelse.dk.';
}