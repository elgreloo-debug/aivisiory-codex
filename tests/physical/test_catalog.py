"""Negative checks for device selection and session proof. Never creates a session."""
import unittest
import io
import tempfile
from pathlib import Path
import iphone
from unittest.mock import patch
from catalog import devices
from iphone import verify_session

class ProofTest(unittest.TestCase):
    def setUp(self):
        self.phone=dict(os='ios',device='iPhone 15',os_version='26',browser='iphone',real_mobile=True)

    def test_device_list(self):
        excluded=[{'device':'iPhone 15 Simulator'},{'os':'Android'},{'browser':'Chrome'},
                  {'real_mobile':'false'},{'real_mobile':None},{'os_version':'26\nBAD=1'}]
        self.assertEqual(devices([{**self.phone,**x} for x in excluded]),[])
        self.assertEqual(devices([self.phone,dict(self.phone,real_mobile='true')]),[('iPhone 15','26')])

    @patch('iphone.record')
    @patch('iphone.api')
    def test_exact_session(self,api,record):
        api.return_value=[self.phone]
        data=dict(self.phone,hashed_id='only-this-session',os_version='26.6')
        del data['real_mobile']
        def verify(row):
            verify_session(row,'only-this-session','iPhone 15','26')
        verify(data)
        for change in ({'hashed_id':'other'},{'device':'iPhone 14'},{'os_version':'27.0'},
                       {'real_mobile':False},{'browser':'Chrome'},{'os':'macOS'}):
            with self.assertRaises(ValueError):
                verify(dict(data,**change))
        api.return_value=[]
        with self.assertRaises(ValueError):
            verify(data)
        self.assertEqual(record.call_count,1)

    @patch('iphone.time.sleep')
    @patch('iphone.verify_session')
    @patch('iphone.api')
    @patch('iphone.urlopen')
    def test_processing_video(self,download,api,verify,sleep):
        api.return_value={'automation_session':{'status':'failed','video_url':'https://video.browserstack.com/fixture'}}
        payload=b'0000ftyp'+b'x'*80
        def stream(data):
            f=io.BytesIO(data)
            f.headers={'Content-Length':str(len(payload))}
            return f
        download.side_effect=[stream(b'processing'),stream(payload[:46]),stream(payload)]
        with tempfile.TemporaryDirectory() as path,patch('iphone.OUT',Path(path)):
            iphone.collect('id','iPhone 14','18')
            self.assertEqual([p.name for p in Path(path).iterdir()],['safari.mp4'])
            self.assertEqual((Path(path)/'safari.mp4').read_bytes(),payload)
            self.assertEqual(verify.call_count,3)
            self.assertEqual(sleep.call_count,2)

if __name__=='__main__':
    unittest.main()
