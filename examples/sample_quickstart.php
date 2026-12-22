<?php
require __DIR__.'/../src/Client.php';
$client = new Deskline\Client('https://deskline.dev', getenv('DESKLINE_SECRET_KEY'));
$page = $client->listCustomers(getenv('DESKLINE_CONNECTION_ID'), ['limit'=>5]);
print_r($page);
