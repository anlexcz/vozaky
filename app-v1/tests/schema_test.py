import json
from pathlib import Path
from jsonschema import Draft202012Validator, FormatChecker
root = Path(__file__).resolve().parents[1]
schema = json.loads((root / "schema/vozaky-1.0.schema.json").read_text())
Draft202012Validator.check_schema(schema)
v = Draft202012Validator(schema, format_checker=FormatChecker())
fixtures = sorted((root / "tests/fixtures").glob("*.json"))
assert len(fixtures) == 6
for f in fixtures:
    data = json.loads(f.read_text())
    v.validate(data)
    data["version"] = "3.0"
    assert not v.is_valid(data), f
print("6 valid fixtures; 6 old versions rejected")
