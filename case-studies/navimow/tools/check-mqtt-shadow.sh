#!/bin/sh

set -eu

case_study_dir=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
repository_dir=$(CDPATH= cd -- "$case_study_dir/../.." && pwd)
vendor_dir=$(
    "$repository_dir/tools/resolve-composer-vendor-dir.sh" \
        "$repository_dir"
)

cd "$repository_dir"

php case-studies/navimow/tests/mqtt-fixtures.php
php case-studies/navimow/tests/winter-mode.php
php case-studies/navimow/tests/season-controller.php
php case-studies/navimow/tests/station-maintenance.php
php case-studies/navimow/tests/rest-client-auth.php
php case-studies/navimow/tests/mqtt-envelope.php
php case-studies/navimow/tests/mqtt-parser.php
php case-studies/navimow/tests/mqtt-symcon-probe.php
php case-studies/navimow/tests/mqtt-shadow-payload.php
php case-studies/navimow/tests/mqtt-continuous-operation.php
php case-studies/navimow/tests/mqtt-continuous-account.php
php case-studies/navimow/tests/mqtt-position-diagnostics.php
php case-studies/navimow/tests/mqtt-position-path-contract.php
php case-studies/navimow/tests/mqtt-receiver-scaffold.php
php case-studies/navimow/tests/mqtt-account-ingestion.php
php case-studies/navimow/tests/mqtt-task-observation-ledger.php
php case-studies/navimow/tests/path-zone-prototype.php
php case-studies/navimow/tests/map-geometry-reducer.php
php case-studies/navimow/tests/local-map-scene-prototype.php
php case-studies/navimow/tests/local-map-svg-renderer.php
php case-studies/navimow/tests/revision-bounded-track-store.php
php case-studies/navimow/tests/mowing-analytics-reducer.php
php case-studies/navimow/tests/mowing-analytics-device.php
php case-studies/navimow/tests/local-map-evidence-contract.php
php case-studies/navimow/tests/local-map-device-lifecycle.php
php case-studies/navimow/tests/local-map-runtime-reducer.php
php case-studies/navimow/tests/local-map-variable-stability.php
php case-studies/navimow/tests/local-map-statistics-variables.php
php case-studies/navimow/tests/local-map-restart-and-disable.php
php case-studies/navimow/tests/local-map-distribution-fileset.php
php case-studies/navimow/tests/mqtt-shadow-diagnostics.php
php case-studies/navimow/tests/mqtt-pilot-checkpoints.php
php case-studies/navimow/tests/mqtt-shadow-reconciliation.php
php case-studies/navimow/tests/mqtt-freshness-hardening.php
php case-studies/navimow/tests/mqtt-transport-lifecycle.php
php case-studies/navimow/tools/validate-distribution.php

"$vendor_dir/bin/phpcs" \
    case-studies/navimow/tests/mqtt-freshness-hardening.php \
    case-studies/navimow/distribution/NavimowAccount/module.php \
    case-studies/navimow/distribution/NavimowDevice/module.php \
    case-studies/navimow/distribution/NavimowMqttReceiver/module.php \
    case-studies/navimow/distribution/libs/Navimow/ApiClient.php \
    case-studies/navimow/distribution/libs/Navimow/LocalMapSceneProjector.php \
    case-studies/navimow/distribution/libs/Navimow/LocalMapSvgRenderer.php \
    case-studies/navimow/distribution/libs/Navimow/MapGeometryReducer.php \
    case-studies/navimow/distribution/libs/Navimow/MowingAnalyticsReducer.php \
    case-studies/navimow/distribution/libs/Navimow/MqttCredentialMapper.php \
    case-studies/navimow/distribution/libs/Navimow/MqttContinuousOperationReducer.php \
    case-studies/navimow/distribution/libs/Navimow/MqttEnvelopeException.php \
    case-studies/navimow/distribution/libs/Navimow/MqttEnvelopeParser.php \
    case-studies/navimow/distribution/libs/Navimow/MqttPayloadException.php \
    case-studies/navimow/distribution/libs/Navimow/MqttPayloadParser.php \
    case-studies/navimow/distribution/libs/Navimow/MqttPathSegmenter.php \
    case-studies/navimow/distribution/libs/Navimow/MqttPartialStateAccumulator.php \
    case-studies/navimow/distribution/libs/Navimow/MqttPositionDiagnostic.php \
    case-studies/navimow/distribution/libs/Navimow/MqttTaskObservationLedger.php \
    case-studies/navimow/distribution/libs/Navimow/MqttTransportConfiguration.php \
    case-studies/navimow/distribution/libs/Navimow/PayloadMapper.php \
    case-studies/navimow/distribution/libs/Navimow/RevisionBoundedTrackStore.php \
    case-studies/navimow/distribution/libs/Navimow/RetainedMapPath.php \
    case-studies/navimow/distribution/libs/Navimow/ZoneStatisticsReducer.php \
    case-studies/navimow/candidate/MapGeometryReducer.php \
    case-studies/navimow/candidate/MowingAnalyticsReducer.php \
    case-studies/navimow/candidate/LocalMapSceneProjector.php \
    case-studies/navimow/candidate/LocalMapSvgRenderer.php \
    case-studies/navimow/candidate/RevisionBoundedTrackStore.php \
    case-studies/navimow/tests/mowing-analytics-reducer.php \
    case-studies/navimow/tests/mowing-analytics-device.php \
    case-studies/navimow/tests/local-map-svg-renderer.php \
    case-studies/navimow/tests/revision-bounded-track-store.php \
    case-studies/navimow/tests/local-map-evidence-contract.php \
    case-studies/navimow/tests/local-map-device-lifecycle.php \
    case-studies/navimow/tests/local-map-runtime-reducer.php \
    case-studies/navimow/tests/local-map-variable-stability.php \
    case-studies/navimow/tests/local-map-statistics-variables.php \
    case-studies/navimow/tests/local-map-restart-and-disable.php \
    case-studies/navimow/tests/local-map-distribution-fileset.php \
    case-studies/navimow/tests/mqtt-position-path-contract.php \
    case-studies/navimow/tests/mqtt-continuous-operation.php \
    case-studies/navimow/tests/mqtt-continuous-account.php

"$vendor_dir/bin/phpstan" analyse \
    --configuration=phpstan.neon \
    --memory-limit=512M \
    --debug \
    --no-progress \
    case-studies/navimow/distribution/NavimowAccount/module.php \
    case-studies/navimow/distribution/NavimowDevice/module.php \
    case-studies/navimow/distribution/NavimowMqttReceiver/module.php \
    case-studies/navimow/distribution/libs/Navimow/ApiClient.php \
    case-studies/navimow/distribution/libs/Navimow/LocalMapSceneProjector.php \
    case-studies/navimow/distribution/libs/Navimow/LocalMapSvgRenderer.php \
    case-studies/navimow/distribution/libs/Navimow/MapGeometryReducer.php \
    case-studies/navimow/distribution/libs/Navimow/MowingAnalyticsReducer.php \
    case-studies/navimow/distribution/libs/Navimow/MqttCredentialMapper.php \
    case-studies/navimow/distribution/libs/Navimow/MqttContinuousOperationReducer.php \
    case-studies/navimow/distribution/libs/Navimow/MqttPayloadParser.php \
    case-studies/navimow/distribution/libs/Navimow/MqttPathSegmenter.php \
    case-studies/navimow/distribution/libs/Navimow/MqttPartialStateAccumulator.php \
    case-studies/navimow/distribution/libs/Navimow/MqttPositionDiagnostic.php \
    case-studies/navimow/distribution/libs/Navimow/MqttTaskObservationLedger.php \
    case-studies/navimow/distribution/libs/Navimow/MqttTransportConfiguration.php \
    case-studies/navimow/distribution/libs/Navimow/RevisionBoundedTrackStore.php \
    case-studies/navimow/distribution/libs/Navimow/RetainedMapPath.php \
    case-studies/navimow/distribution/libs/Navimow/ZoneStatisticsReducer.php \
    case-studies/navimow/candidate/MapGeometryReducer.php \
    case-studies/navimow/candidate/MowingAnalyticsReducer.php \
    case-studies/navimow/candidate/LocalMapSceneProjector.php \
    case-studies/navimow/candidate/LocalMapSvgRenderer.php \
    case-studies/navimow/candidate/RevisionBoundedTrackStore.php \
    case-studies/navimow/tests/local-map-svg-renderer.php \
    case-studies/navimow/tests/revision-bounded-track-store.php \
    case-studies/navimow/tests/mqtt-position-path-contract.php \
    case-studies/navimow/tests/mqtt-continuous-operation.php

php case-studies/navimow/tests/retained-map-path.php

printf '%s\n' "Navimow MQTT shadow offline checks passed."
