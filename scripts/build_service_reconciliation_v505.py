#!/usr/bin/env python3
"""Refresh the static service matrix from the v505 candidate contracts."""
import csv
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
contract_path = ROOT / 'config/service_io_contracts_v505.json'
matrix_path = ROOT / 'verification/v505/SERVICE_35_CONTRACT_RECONCILIATION_v505.csv'

with contract_path.open(encoding='utf-8') as handle:
    contracts = json.load(handle)
with matrix_path.open(encoding='utf-8-sig', newline='') as handle:
    prior = {row['service_id']: row for row in csv.DictReader(handle)}

def flatten(schema, prefix=''):
    result = []
    if not isinstance(schema, dict):
        return result
    for key, value in schema.get('properties', {}).items():
        path = f'{prefix}.{key}' if prefix else key
        types = value.get('type', 'unspecified')
        result.append(f'{path}:{types}')
        result.extend(flatten(value, path))
    if isinstance(schema.get('items'), dict):
        result.extend(flatten(schema['items'], prefix + '[]'))
    for index, branch in enumerate(schema.get('oneOf', []), 1):
        result.extend(flatten(branch, f'{prefix}branch{index}'))
    return result

extra = ['runtime_context_fields', 'empty_input_behavior', 'input_branch_count',
         'output_nested_schema_state', 'source_provenance_scope',
         'result_envelope_required_fields', 'route_error_codes',
         'user_result_example_state']
fields = list(next(iter(prior.values())))
for field in extra:
    if field not in fields:
        fields.append(field)

with matrix_path.open('w', encoding='utf-8-sig', newline='') as handle:
    writer = csv.DictWriter(handle, fieldnames=fields)
    writer.writeheader()
    for contract in contracts:
        service_id = contract['service_id']
        row = dict(prior.get(service_id, {}))
        schema = contract.get('workspace_data_schema', {})
        branches = schema.get('oneOf', [schema])
        row.update({
            'service_id': service_id,
            'input_documented_fields': ' | '.join(sorted({
                key for branch in branches for key in branch.get('properties', {})
            })),
            'nested_input_fields': ' | '.join(dict.fromkeys(
                path for branch in branches for path in flatten(branch)
            )),
            'detail_output_keys_static': ' | '.join(
                contract.get('service_specific_detail_output_schema', {}).get('properties', {})
            ),
            'runtime_context_fields': ' | '.join(
                contract.get('runtime_context_schema', {}).get('required', [])
            ) or 'none identified statically',
            'empty_input_behavior': contract.get('empty_input_branch', {}).get(
                'result', 'NOT_DOCUMENTED'
            ),
            'input_branch_count': str(len(branches)),
            'output_nested_schema_state': contract.get(
                'service_specific_detail_output_schema', {}
            ).get('schema_state', 'UNRESOLVED'),
            'source_provenance_scope': contract.get(
                'input_contract_reconciliation', {}
            ).get('nested_shape_source', 'NOT_MAPPED'),
            'result_envelope_required_fields': ' | '.join(
                contract.get('service_result_envelope_schema', {}).get('required', [])
            ),
            'route_error_codes': ' | '.join(
                contract.get('service_route_error_schema', {}).get('properties', {})
                .get('error', {}).get('enum', [])
            ),
            'user_result_example_state': 'NOT_AUTHORED_NO_FACTUAL_EXAMPLE_WITHOUT_ACCEPTED_SAMPLE',
            'acceptance_state': 'NOT_RUN',
        })
        writer.writerow(row)

print(f'Wrote {len(contracts)} static service reconciliation rows')
