<?php

namespace ApiLib\v2\Plugins;

use Api;

class Support extends Api
{

    public function __construct($url = false, $key = false)
    {
        parent::__construct($url, $key);
    }

    public function createTicket($vars)
    {
        return $this->init()->addParam('payload', $vars)->post('v2/plugins/support/tickets')->response();
    }

}
