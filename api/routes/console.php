<?php

use App\Jobs\CleanupMedia;

Schedule::job(new CleanupMedia())->hourly();
