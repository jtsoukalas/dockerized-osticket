<?php
/*********************************************************************
    pages/index.php

    Custom pages of the site (Admin Panel > Manage > Pages, type "other").
    React portal page; the text comes from client-api.php.

    Peter Rotich <peter@osticket.com>
    Jared Hancock <jared@osticket.com>
    Copyright (c)  2006-2013 osTicket
    http://www.osticket.com

    Released under the GNU General Public License WITHOUT ANY WARRANTY.
    See LICENSE.TXT for details.

    vim: expandtab sw=4 ts=4 sts=4:
**********************************************************************/
@chdir(dirname(__file__).'/../');
require_once('client.inc.php');
require_once(CLIENTINC_DIR.'shell.inc.php');
// the address of the page: pages/<name>
client_app_shell(array('slug' => Format::slugify(Osticket::get_path_info())));
