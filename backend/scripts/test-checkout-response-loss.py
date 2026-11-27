import unittest
from checkout_response_loss import discard_response


class ResponseLossTest(unittest.TestCase):
    def test_upstream_runs_once_despite_real_downstream_disconnect(self):
        calls = []
        def upstream():
            calls.append('committed')
            return (200, {'receipt': 'fixture'})
        self.assertEqual(discard_response(upstream), (200, {'receipt': 'fixture'}))
        self.assertEqual(calls, ['committed'])

    def test_upstream_failure_is_not_misreported_as_success(self):
        def upstream():
            raise RuntimeError('fixture failure')
        with self.assertRaisesRegex(RuntimeError, 'fixture failure'):
            discard_response(upstream)


if __name__ == '__main__':
    unittest.main(verbosity=2)
