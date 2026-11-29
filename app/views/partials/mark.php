<?php
/** ThinkOTB mark: the box, with a diamond breaking out of it. $markBox = stroke colour of the box. */
$markBox = $markBox ?? '#1A1A2E';
$markFill = $markFill ?? '#FFFFFF';
?><svg class="mark" viewBox="0 0 64 64" width="<?= (int) ($markSize ?? 36) ?>" height="<?= (int) ($markSize ?? 36) ?>" aria-hidden="true">
  <rect x="5" y="9" width="42" height="42" rx="2" fill="none" stroke="<?= $markBox ?>" stroke-width="4"/>
  <rect x="17" y="21" width="26" height="26" transform="rotate(45 30 34)" fill="<?= $markFill ?>" stroke="#C0392B" stroke-width="4"/>
  <path d="M45 11 L55 2" stroke="#C0392B" stroke-width="3.5" stroke-linecap="round"/>
  <path d="M49 2 H56 V8" fill="none" stroke="#C0392B" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
</svg>
