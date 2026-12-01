<?php
/** The "service" parameter of PATCH/DELETE /integrations. */
$service = Api::string('service', true);
if (!in_array($service, IntegrationController::SERVICES, true)) {
	Api::error("Parameter 'service' must be one of: " . implode(", ", IntegrationController::SERVICES));
}
return $service;
