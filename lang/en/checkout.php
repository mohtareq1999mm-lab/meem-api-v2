<?php

// B8b: order-flow keys only. The rest of the legacy checkout catalogue lands with
// the checkout ticket (B8b deviation 5).
return [
    'shipping_type_unsupported' => 'The selected shipping type is not supported.',
    'shipping_type_unavailable' => 'The selected shipping type is not available for this order.',
    'flow_ambiguous' => 'Multiple active flows exist for this shipping type. Select a flow explicitly.',
    'flow_mismatch' => 'The selected flow does not belong to the requested shipping type.',
    'flow_inactive' => 'The selected flow is not active and cannot be used for new orders.',
    'flow_status_inflight_block' => 'Cannot deactivate status :code while in-flight orders are using it.',
    'flow_statuses_required' => 'The flow must contain at least one status.',
    'flow_statuses_duplicate' => 'The flow must not contain duplicate statuses.',
    'flow_not_configured' => 'No active order flow is configured for this shipping type.',
    'status_target_forbidden' => 'You are not authorized to move orders to :status.',
    'flow_statuses_unknown' => 'One or more statuses do not exist.',
    'flow_status_inactive' => 'Status :code is inactive and cannot be added to a flow.',
    'flow_deactivate_last_active' => 'Cannot deactivate the last active flow for this shipping type.',
    'flow_input_key_invalid' => 'Input key must start with a letter and contain only lowercase letters, numbers and underscores.',
    'flow_input_type_unsupported' => 'Unsupported input type.',
    'flow_input_source_unsupported' => 'Unsupported input source.',
    'flow_input_required_at_invalid' => 'required_at must be checkout or transition:<status>.',
    'flow_input_required_at_unknown_status' => 'required_at references an unknown status.',
    'flow_input_label_required' => 'Input label (en) is required.',
    'flow_input_key_taken' => 'This input key already exists in the flow.',
    'flow_input_key_duplicate_request' => 'Duplicate input key in the same request: :key.',
    'flow_input_sort_duplicate_request' => 'Duplicate sort order in the same request: :sort_order.',
    'flow_input_sort_taken' => 'This sort order is already used in the flow: :sort_order.',
    'flow_input_key_immutable' => 'Input key cannot be changed. Create a new input instead.',
    'flow_input_inflight_block' => 'Cannot change required input :key while in-flight orders exist on this flow.',
];
