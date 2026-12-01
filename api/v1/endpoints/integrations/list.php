<?php
$auth = Api::requireAccess();
Api::json(IntegrationController::describe($auth["userID"]));
