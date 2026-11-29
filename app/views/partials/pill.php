<?php $pb = risk_band($pillScore); ?>
<span class="pill band-<?= e($pb['key']) ?>"><?= $pillScore === null ? 'Pending' : (int) $pillScore . '%' ?></span>
