<?php

use Illuminate\Database\Eloquent\Model;

// Prevent lazy loading in non-production
Model::preventLazyLoading(!app()->isProduction());

// Prevent silently discarding attributes
Model::preventSilentlyDiscardingAttributes(!app()->isProduction());
