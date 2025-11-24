<?php
/**
 * app/dashboard/modules/trend/view.php
 * Thin wrapper: kizárólag az egységes (unified) trend panelt tölti be.
 * NINCS legacy trend, NINCS külön analytics itt – minden a trend_unified modulban van.
 */
require __DIR__ . '/../trend_unified/view.php';
