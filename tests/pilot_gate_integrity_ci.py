"""Fail closed on pilot acceptance traceability, without claiming full release readiness."""
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
REGISTRY = ROOT / "config/decline_acceptance_gates_20261117.json"
SCOPE = ROOT / "config/first_pilot_scope_20261115.json"
EXPECTED = {
    "service:decline_detection:repeat_cancel_retry",
    "service:decline_detection:browser_all_locales",
    "service:decline_detection:row_size_time_limits",
    "service:decline_detection:complete_specification",
    "service:decline_detection:all_branch_oracles",
    "service:decline_detection:invalid_empty_boundary",
    "service:decline_detection:recommendation_chain",
    "service:decline_detection:persistence_and_access",
    "service:decline_detection:visual_pdf_and_reading_order",
    "service:decline_detection:accessibility_and_pdfua",
    "factor:P05:specification",
    "factor:P05:source_contract",
    "factor:P05:algorithm_and_counterexamples",
    "factor:P05:recommendation_ui_pdf_reanalysis",
}
ALLOWED = {"LOCAL", "MANUAL", "EXTERNAL"}


def main():
    registry = json.loads(REGISTRY.read_text(encoding="utf-8"))
    scope = json.loads(SCOPE.read_text(encoding="utf-8"))
    rows = registry["criteria"]
    ids = [row["id"] for row in rows]
    assert len(ids) == len(set(ids)) and set(ids) == EXPECTED, "P05 criteria missing, duplicated or silently added"
    by_kind = {k: [] for k in ALLOWED}
    for row in rows:
        key = row["id"]
        assert row["status"] == "OPEN", f"Unverified gate promotion: {key}"
        assert row["bounded_scope"].strip(), f"Missing bounded scope: {key}"
        assert row["full_gate_remaining"].strip(), f"Missing full acceptance gap: {key}"
        assert row["evidence"] and len(row["evidence"]) == len(set(row["evidence"])), f"Missing/duplicate evidence: {key}"
        for path in row["evidence"]:
            assert not path.startswith("/") and ".." not in Path(path).parts, f"Unsafe evidence path: {path}"
            assert (ROOT / path).is_file(), f"Missing evidence file for {key}: {path}"
        actions = row["remaining_actions"]
        assert actions and set(actions).issubset(ALLOWED), f"Unclassified blocker: {key}"
        for kind, action in actions.items():
            assert isinstance(action, str) and action.strip(), f"Empty action: {key}/{kind}"
            by_kind[kind].append(key)
    assert scope["status"] == "NO_GO" and scope["publication_authorized"] is False
    assert scope["customer_access_enabled"] is False and scope["accepted_services"] == []
    assert scope["all_35_services_and_349_factors_retained"] is True
    assert scope["candidates"][0]["service"] == "decline_detection"
    assert scope["candidates"][0]["factor_ids"] == ["P05"]
    print(json.dumps({
        "status": "PASS", "scope": "gate inventory integrity, NOT runtime acceptance",
        "criteria": len(rows), "full_gate_promotions": 0,
        "local_action_gates": sorted(by_kind["LOCAL"]),
        "manual_action_gates": sorted(by_kind["MANUAL"]),
        "external_action_gates": sorted(by_kind["EXTERNAL"]),
        "release": "NO_GO"
    }, ensure_ascii=False))


if __name__ == "__main__":
    main()
    # Run the pilot's calculation check separately from the inventory assertion.
    from decline_cross_mode_oracle import main as check_decline_calculations
    check_decline_calculations()
