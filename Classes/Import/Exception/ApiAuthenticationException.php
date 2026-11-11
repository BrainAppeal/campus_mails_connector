<?php

declare(strict_types=1);

namespace BrainAppeal\CampusMailsConnector\Import\Exception;

/**
 * The Campus Mails API denied access (HTTP 401/403); stops the whole import
 */
class ApiAuthenticationException extends ApiException {}
