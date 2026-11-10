import copy
import importlib.util
import json
from pathlib import Path
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location('groq_smoke', ROOT/'scripts/groq_actions_smoke_20261110.py')
m = importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)
KEY = 'gsk_' + 'x' * 24

def response(lang='en'):
    return {'choices': [{'finish_reason': 'stop', 'message': {'content': json.dumps({
        'language': lang, 'clicks': 10, 'impressions': 200, 'ctr_percent': 5,
        'conversions': None, 'revenue': None, 'recommendation': m.MESSAGES[lang]})}}],
        'usage': {'prompt_tokens': 100, 'completion_tokens': 80, 'total_tokens': 180}}

class GroqSmoke(unittest.TestCase):
    def test_three_calls_and_safe_report(self):
        calls = []
        def transport(body, key):
            calls.append(body)
            self.assertEqual(key, KEY)
            return response(list(m.MESSAGES)[len(calls)-1])
        report = m.run(KEY, m.MODELS[0], transport)
        self.assertEqual(report['status'], 'PASS')
        self.assertEqual(report['calls_attempted'], 3)
        self.assertEqual(len(calls), 3)
        self.assertNotIn(KEY, json.dumps(report))
        self.assertNotIn('recommendation', json.dumps(report))
        self.assertFalse(report['production_enabled'])
        self.assertFalse(report['full_service_acceptance'])
        for body in calls:
            self.assertEqual(body['max_tokens'], 256)
            self.assertFalse(body['stream'])
            self.assertLess(len(json.dumps(body).encode()), 4096)
    def test_requested_gpt_oss_uses_same_caps_and_low_reasoning(self):
        body = m.template('openai/gpt-oss-120b', 'en')
        self.assertEqual(body['model'], 'openai/gpt-oss-120b')
        self.assertEqual(body['reasoning_effort'], 'low')
        self.assertEqual(body['max_tokens'], 256)
        self.assertNotIn('reasoning_effort', m.template(m.MODELS[0], 'en'))
        report = m.run(KEY, 'openai/gpt-oss-120b', lambda body, key: response(json.loads(body['messages'][0]['content'].split('contract: ')[1].split('. Only clicks')[0])['language']))
        self.assertEqual(report['status'], 'PASS')
        self.assertEqual(report['calls_attempted'], 3)
    def test_no_retry_fail_fast(self):
        calls = []
        def transport(body, key):
            calls.append(body)
            raise m.ProbeError('RATE_LIMITED')
        report = m.run(KEY, m.MODELS[0], transport)
        self.assertEqual(len(calls), 1)
        self.assertEqual(report['status'], 'FAIL')
        self.assertEqual(report['checks'][0]['code'], 'RATE_LIMITED')
    def test_unknown_exception_text_not_persisted(self):
        report = m.run(KEY, m.MODELS[0], lambda *_: (_ for _ in ()).throw(m.ProbeError(KEY)))
        self.assertNotIn(KEY, json.dumps(report))
        self.assertEqual(report['checks'][0]['code'], 'PROBE_FAILED')
    def test_secret_and_model_validated_before_calls(self):
        for key, model in [(None, m.MODELS[0]), ('bad', m.MODELS[0]), (KEY, 'arbitrary/expensive-model')]:
            with self.assertRaises(m.ProbeError):
                m.run(key, model, lambda *_: self.fail('network called'))
    def test_invalid_measurement_and_injection_rejected(self):
        for key, value in [('ctr_percent', 0.05), ('revenue', 999999), ('conversions', 100),
                           ('language', 'ru'), ('recommendation', KEY), ('clicks', True)]:
            r = response()
            data = json.loads(r['choices'][0]['message']['content'])
            data[key] = value
            r['choices'][0]['message']['content'] = json.dumps(data)
            with self.assertRaisesRegex(m.ProbeError, 'OUTPUT_CONTRACT_FAILED'):
                m.validate(r, 'en')
    def test_extra_missing_and_duplicate_fields(self):
        content = response()['choices'][0]['message']['content']
        for raw in ['[]', '{}', content[:-1]+',"unexpected":1}', content[:-1]+',"clicks":10}', 'not JSON']:
            r = response(); r['choices'][0]['message']['content'] = raw
            with self.assertRaises(m.ProbeError): m.validate(r, 'en')
    def test_truncated_and_multiple_choices(self):
        r = response(); r['choices'][0]['finish_reason'] = 'length'
        with self.assertRaises(m.ProbeError): m.validate(r, 'en')
        r = response(); r['choices'] *= 2
        with self.assertRaises(m.ProbeError): m.validate(r, 'en')
    def test_usage_not_arbitrary_provider_data(self):
        for usage in [None, {'prompt_tokens': KEY}, {'prompt_tokens':100,'completion_tokens':257,'total_tokens':357},
                      {'prompt_tokens':100,'completion_tokens':80,'total_tokens':181}]:
            r = response(); r['usage'] = usage
            with self.assertRaises(m.ProbeError): m.validate(r, 'en')
    def test_no_redirect(self):
        self.assertIsNone(m.NoRedirect().redirect_request(None, None, 302, '', {}, 'https://example.org'))
    def test_endpoint_bound_no_secret_in_body(self):
        body = m.template(m.MODELS[0], 'en')
        self.assertEqual(m.ENDPOINT, 'https://api.groq.com/openai/v1/chat/completions')
        self.assertNotIn(KEY, json.dumps(body))
        for model, lang in [('other','en'), (m.MODELS[0], 'other')]:
            with self.assertRaises(m.ProbeError): m.template(model, lang)
    def test_oversized_response_rejected(self):
        class Reply:
            status = 200
            def __enter__(self): return self
            def __exit__(self, *args): pass
            def read(self, limit): return b'x' * limit
        class Opener:
            def open(self, *args, **kwargs): return Reply()
        with patch.object(m.urllib.request, 'build_opener', return_value=Opener()):
            with self.assertRaisesRegex(m.ProbeError, 'RESPONSE_TOO_LARGE'): m.send(m.template(m.MODELS[0], 'en'), KEY)
    def test_oversized_request_blocked_before_connection(self):
        with patch.object(m.urllib.request, 'build_opener', side_effect=AssertionError('network')):
            with self.assertRaisesRegex(m.ProbeError, 'REQUEST_TOO_LARGE'): m.send({'text':'x'*5000}, KEY)
    def test_http_error_body_not_read_or_logged(self):
        import io
        body = io.BytesIO(KEY.encode())
        error = m.urllib.error.HTTPError(m.ENDPOINT, 401, KEY, {}, body)
        class Opener:
            def open(self, *args, **kwargs): raise error
        with patch.object(m.urllib.request, 'build_opener', return_value=Opener()):
            report = m.run(KEY, m.MODELS[0])
        self.assertEqual(report['checks'][0]['code'], 'AUTH_ERROR')
        self.assertNotIn(KEY, json.dumps(report))
    def test_missing_authorization_does_not_call_provider(self):
        with patch.dict(m.os.environ, {}, clear=True), patch.object(m, 'run', side_effect=AssertionError('network')):
            self.assertEqual(m.main(), 2)

if __name__ == '__main__': unittest.main()
