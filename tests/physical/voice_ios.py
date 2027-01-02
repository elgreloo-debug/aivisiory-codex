"""Проверка реального VoiceOver через XCUITest на iOS 27+. Никаких замен DOM-аудитом."""
import time
from selenium.webdriver.common.by import By

def check(driver,lang,base,shot,record,save):
    actions=[]
    def note(name,**data):
        actions.append(dict(action=name,**data))
        record('voice',actions)
    def mobile(name,**args):
        try:
            result=driver.execute_script('mobile: '+name,args)
            if name=='isVoiceOverEnabled' and isinstance(result,dict):
                result=result.get('enabled')
            if name in ('voiceOverCurrentSpeech','voiceOverMove'):
                if isinstance(result,dict):
                    result=result.get('utterance')
                text=str(result)[:180]
                if '@' in text or 'http' in text:
                    text='Скрыто'
                note(name,utterance=text)
            else:
                note(name,enabled=result if isinstance(result,bool) else None)
            return result
        except Exception as exc:
            msg=(str(getattr(exc,'msg','')).splitlines() or [''])[0][:200]
            note(name,error=type(exc).__name__,message=msg if not any(c in msg for c in ('@','http','sessionId')) else '')
    driver.get(base+'/login?lang='+lang)
    assert driver.find_element(By.TAG_NAME,'html').get_attribute('lang')==lang
    shot(driver,'до')
    driver.command_executor._commands['ctxGet']=('GET','/session/$sessionId/context')
    driver.command_executor._commands['ctxSet']=('POST','/session/$sessionId/context')
    original=driver.execute('ctxGet')['value']
    note('Safari',automation=driver.capabilities.get('automationName'),version=driver.capabilities.get('platformVersion'))
    mobile('isVoiceOverEnabled')
    try:
        driver.execute('ctxSet',{'name':'NATIVE_APP'})
        before=mobile('isVoiceOverEnabled')
        mobile('voiceOverCurrentSpeech')
        if isinstance(before,bool):
            try:
                if not before:
                    mobile('enableVoiceOver')
                    time.sleep(1)
                if mobile('isVoiceOverEnabled') is True:
                    for i in range(18):
                        mobile('voiceOverMove',direction='forward')
                        shot(driver,'диктор-'+str(i))
            finally:
                if not before:
                    for _ in range(3):
                        mobile('disableVoiceOver')
                        time.sleep(.6)
                        if mobile('isVoiceOverEnabled') is False:
                            break
                    else:
                        raise RuntimeError('Не подтверждено выключение VoiceOver')
        else:
            note('Нет исходного статуса, изменение настроек пропущено')
    finally:
        driver.execute('ctxSet',{'name':original})
    save('Диктор iOS',status='NOT VERIFIED',note='Сверить фактическое чтение и фокус')
