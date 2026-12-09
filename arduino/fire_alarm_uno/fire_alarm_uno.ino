#include <Wire.h>
#include <LiquidCrystal_I2C.h>
#include <DHT.h>
#include <SoftwareSerial.h>
#include <EEPROM.h>

const byte PIN_MQ2        = A0;
const byte PIN_FLAME1     = 2;
const byte PIN_FLAME2     = 3;
const byte PIN_DHT        = 4;
const byte PIN_LED_YELLOW = 5;
const byte PIN_LED_RED    = 6;
const byte PIN_LED_GREEN  = 13;
const byte PIN_PIEZO      = 7;
const byte PIN_BUTTON     = 8;
const byte PIN_RELAY_PUMP = 9;
const byte PIN_RELAY_AD16 = 10;
const byte PIN_ESP_TX     = 11;
const byte PIN_ESP_RX     = 12;

const int   SMOKE_WARN    = 200;
const int   SMOKE_ALARM   = 400;
const int   SMOKE_HYST    = 20;
const float HEAT_WARN     = 35.0;
const float HEAT_ALARM    = 40.0;
const float TEMP_HYST     = 0.5;
const bool  HEAT_WARN_BEEP = true;
const float TEMP_RISE_C   = 2.0;
const byte  TEMP_SAMPLES  = 10;

const bool RELAY_ACTIVE_LOW = true;
const bool FLAME_ACTIVE_LOW = true;
const bool PUMP_ENABLED     = false;
const bool ALLOW_CMS_RESET  = true;
const byte LCD_ADDRESS      = 0x27;

const unsigned long MQ2_WARMUP_MS    = 60000;
const unsigned long FLAME_CONFIRM_MS = 5000;
const unsigned long SPRAY_MS         = 4000;
const unsigned long SPRAY_PAUSE_MS   = 3000;
const byte          MAX_SPRAYS       = 5;
const unsigned long BUTTON_HOLD_MS   = 300;
const unsigned long BUTTON_IGNORE_MS = 1000;
const unsigned long SEND_EVERY_MS    = 2000;
const unsigned long LCD_REFRESH_MS   = 15000;
const unsigned long RESET_PROMPT_MS  = 60000;

const int EE_ALARM = 0;
const int EE_BOOTS = 2;

LiquidCrystal_I2C lcd(LCD_ADDRESS, 16, 2);
DHT dht(PIN_DHT, DHT22);
SoftwareSerial esp(PIN_ESP_RX, PIN_ESP_TX);

bool fireAlarm     = false;
byte smokeLevel    = 0;
byte smokeSilenced = 0;
byte heatLevel     = 0;
byte heatSilenced  = 0;

float temperature = NAN;
float humidity    = NAN;
int   smoke       = 0;
bool  flameNow    = false;
unsigned long flameSince = 0;

float tempHistory[TEMP_SAMPLES];
byte  tempCount = 0;
byte  tempIndex = 0;
byte  dhtFails  = 0;

bool pumpOn = false;
bool ad16On = false;
unsigned long pumpChangedAt  = 0;
unsigned long relayChangedAt = 0;
byte sprayCount = 0;

unsigned long lastDht = 0, lastSend = 0, lastLcd = 0, lastLcdInit = 0;
bool lcdNeedsInit = false;

bool buttonLatched = false;
bool buttonStuck   = false;
unsigned long buttonDownSince = 0;

unsigned long resetShownAt = 0;
char resetSource[8] = "";
byte bootCount = 0;
unsigned long allNormalSince = 0;

char rxBuf[16];
byte rxLen = 0;

void sendLine(const String &line) {
  esp.println(line);
  Serial.println(line);
}

void writeRelay(byte pin, bool on) {
  bool level = RELAY_ACTIVE_LOW ? !on : on;
  digitalWrite(pin, level ? HIGH : LOW);
}

void setAD16(bool on) {
  if (ad16On == on) return;
  ad16On = on;
  writeRelay(PIN_RELAY_AD16, on);
  relayChangedAt = millis();
  Serial.println(on ? F("[AD16] ON") : F("[AD16] OFF"));
}

void setPump(bool on) {
  if (!PUMP_ENABLED) on = false;
  if (pumpOn == on) return;
  pumpOn = on;
  pumpChangedAt = millis();
  writeRelay(PIN_RELAY_PUMP, on);
  relayChangedAt = millis();
  lcdNeedsInit = true;
  Serial.println(on ? F("[pump] ON") : F("[pump] OFF"));
  if (on) {
    sprayCount++;
    sendLine("E,SPRAY," + String(sprayCount));
  }
}

void saveAlarm() {
  EEPROM.update(EE_ALARM, fireAlarm ? 0xA1 : 0xA0);
}

bool flameDetected(byte pin) {
  bool v = digitalRead(pin);
  return FLAME_ACTIVE_LOW ? (v == LOW) : (v == HIGH);
}

void startLcd() {
  lcd.init();
  lcd.backlight();
  lcd.clear();
  lastLcdInit = millis();
}

void lcdRow(byte row, const char *text) {
  char buf[17];
  byte i = 0;
  for (; i < 16 && text[i] != '\0'; i++) buf[i] = text[i];
  for (; i < 16; i++) buf[i] = ' ';
  buf[16] = '\0';
  lcd.setCursor(0, row);
  lcd.print(buf);
}

void resetAlarms(const char *source) {
  fireAlarm = false;
  saveAlarm();
  smokeSilenced = smokeLevel;
  heatSilenced  = heatLevel;
  setPump(false);
  sprayCount = 0;
  flameSince = 0;
  pumpChangedAt = 0;
  strncpy(resetSource, source, sizeof(resetSource) - 1);
  resetSource[sizeof(resetSource) - 1] = '\0';
  resetShownAt = millis();
  Serial.print(F("[reset] by "));
  Serial.println(source);
  sendLine(String("E,RESET,") + source);
}

void setup() {
  writeRelay(PIN_RELAY_AD16, false);
  writeRelay(PIN_RELAY_PUMP, false);
  pinMode(PIN_RELAY_AD16, OUTPUT);
  pinMode(PIN_RELAY_PUMP, OUTPUT);
  writeRelay(PIN_RELAY_AD16, false);
  writeRelay(PIN_RELAY_PUMP, false);

  pinMode(PIN_FLAME1, INPUT);
  pinMode(PIN_FLAME2, INPUT);
  pinMode(PIN_BUTTON, INPUT_PULLUP);
  pinMode(PIN_LED_YELLOW, OUTPUT);
  pinMode(PIN_LED_RED, OUTPUT);
  pinMode(PIN_LED_GREEN, OUTPUT);
  pinMode(PIN_PIEZO, OUTPUT);
  digitalWrite(PIN_PIEZO, LOW);

  Serial.begin(9600);
  esp.begin(9600);

  bootCount = EEPROM.read(EE_BOOTS) + 1;
  EEPROM.update(EE_BOOTS, bootCount);
  Serial.print(F("=== Uno started. Start number: "));
  Serial.println(bootCount);

  bool restored = EEPROM.read(EE_ALARM) == 0xA1;
  if (restored) {
    fireAlarm = true;
    setAD16(true);
    digitalWrite(PIN_PIEZO, HIGH);
    Serial.println(F("Flame alarm was on before the restart: restored."));
  }

  if (digitalRead(PIN_BUTTON) == LOW) {
    buttonStuck = true;
    Serial.println(F("WARNING: reset button reads PRESSED. Use two opposite corner legs."));
  }

  dht.begin();
  startLcd();
  lcdRow(0, "Fire Alarm Sys");
  lcdRow(1, restored ? "Restarted!" : "Starting...");
  if (!restored) delay(1500);

  sendLine("E,BOOT," + String(bootCount));
}

void loop() {
  unsigned long now = millis();

  smoke = analogRead(PIN_MQ2);
  flameNow = flameDetected(PIN_FLAME1) || flameDetected(PIN_FLAME2);

  if (now - lastDht >= 2000) {
    lastDht = now;
    float t = dht.readTemperature();
    float h = dht.readHumidity();
    if (isnan(t) || isnan(h)) {
      if (dhtFails < 255) dhtFails++;
      Serial.println(F("[DHT22] read failed"));
      if (dhtFails >= 3) { temperature = NAN; humidity = NAN; }
    } else {
      dhtFails = 0;
      temperature = t;
      humidity = h;
      tempHistory[tempIndex] = t;
      tempIndex = (tempIndex + 1) % TEMP_SAMPLES;
      if (tempCount < TEMP_SAMPLES) tempCount++;
    }
  }

  if (flameNow) { if (flameSince == 0) flameSince = now; }
  else flameSince = 0;
  bool flameConfirmed = flameSince != 0 && now - flameSince >= FLAME_CONFIRM_MS;

  if (flameConfirmed && !fireAlarm) {
    fireAlarm = true;
    saveAlarm();
    sendLine("E,ALARM,FLAME");
  }

  bool warmedUp = now >= MQ2_WARMUP_MS;
  byte sTarget = 0;
  if (warmedUp) {
    if (smoke >= SMOKE_ALARM) sTarget = 2;
    else if (smoke >= SMOKE_WARN) sTarget = 1;
    if (smokeLevel == 2 && sTarget < 2 && smoke >= SMOKE_ALARM - SMOKE_HYST) sTarget = 2;
    if (smokeLevel >= 1 && sTarget == 0 && smoke >= SMOKE_WARN - SMOKE_HYST) sTarget = 1;
  }
  if (sTarget != smokeLevel) {
    smokeLevel = sTarget;
    if (smokeLevel == 2)      sendLine("E,SMOKE_ALARM," + String(smoke));
    else if (smokeLevel == 1) sendLine("E,SMOKE_WARN," + String(smoke));
    else                      sendLine("E,SMOKE_CLEAR," + String(smoke));
  }
  if (smokeSilenced > smokeLevel) smokeSilenced = smokeLevel;

  bool tempRising = false;
  if (!isnan(temperature) && tempCount >= 2) {
    byte oldest = (tempCount < TEMP_SAMPLES) ? 0 : tempIndex;
    tempRising = temperature - tempHistory[oldest] >= TEMP_RISE_C;
  }

  byte target = 0;
  if (!isnan(temperature)) {
    if (temperature >= HEAT_ALARM) target = 2;
    else if (temperature >= HEAT_WARN || tempRising) target = 1;
    if (heatLevel == 2 && target < 2 && temperature >= HEAT_ALARM - TEMP_HYST) target = 2;
    if (heatLevel >= 1 && target == 0 && temperature >= HEAT_WARN - TEMP_HYST) target = 1;
  }
  if (target != heatLevel) {
    heatLevel = target;
    String t = isnan(temperature) ? String("") : String(temperature, 1);
    if (heatLevel == 2)      sendLine("E,HEAT_ALARM," + t);
    else if (heatLevel == 1) sendLine("E,HEAT_WARN," + t);
    else                     sendLine("E,HEAT_CLEAR," + t);
  }
  if (heatSilenced > heatLevel) heatSilenced = heatLevel;

  byte smokeActive = (smokeLevel > smokeSilenced) ? smokeLevel : 0;
  byte heatActive  = (heatLevel > heatSilenced) ? heatLevel : 0;
  bool anyActive   = fireAlarm || smokeActive > 0 || heatActive > 0;

  bool sensorsNormal = !flameNow && smokeLevel == 0 && heatLevel == 0;
  if (sensorsNormal) { if (allNormalSince == 0) allNormalSince = now; }
  else allNormalSince = 0;

  if (pumpOn) {
    if (now - pumpChangedAt >= SPRAY_MS) setPump(false);
  } else {
    bool wantSpray = fireAlarm && flameConfirmed && sprayCount < MAX_SPRAYS;
    if (wantSpray && (pumpChangedAt == 0 || now - pumpChangedAt >= SPRAY_PAUSE_MS)) setPump(true);
  }

  bool b = digitalRead(PIN_BUTTON);
  if (buttonStuck && b == HIGH) buttonStuck = false;
  bool canPress = !buttonStuck && now - relayChangedAt >= BUTTON_IGNORE_MS;
  if (b == LOW && canPress) {
    if (buttonDownSince == 0) buttonDownSince = now;
    if (!buttonLatched && now - buttonDownSince >= BUTTON_HOLD_MS) {
      buttonLatched = true;
      Serial.println(F("[button] pressed"));
      if (anyActive) resetAlarms("BUTTON");
    }
  } else if (b == HIGH) {
    buttonDownSince = 0;
    buttonLatched = false;
  }

  while (esp.available()) {
    char c = esp.read();
    if (c == '\n' || c == '\r') {
      if (rxLen > 0) {
        rxBuf[rxLen] = '\0';
        if (ALLOW_CMS_RESET && strcmp(rxBuf, "RESET") == 0 && anyActive) resetAlarms("CMS");
        rxLen = 0;
      }
    } else if (rxLen < sizeof(rxBuf) - 1) {
      rxBuf[rxLen++] = c;
    }
  }

  smokeActive = (smokeLevel > smokeSilenced) ? smokeLevel : 0;
  heatActive  = (heatLevel > heatSilenced) ? heatLevel : 0;
  bool redLevel    = fireAlarm || heatActive == 2 || smokeActive == 2;
  bool yellowLevel = !redLevel && (heatActive == 1 || smokeActive == 1);

  bool blinkFast = (now / 300) % 2;
  bool blinkSlow = (now / 500) % 2;
  digitalWrite(PIN_LED_RED, (redLevel && blinkFast) ? HIGH : LOW);
  digitalWrite(PIN_LED_YELLOW, (yellowLevel && blinkSlow) ? HIGH : LOW);
  bool allClear = !redLevel && !yellowLevel;
  digitalWrite(PIN_LED_GREEN, (allClear && (warmedUp || blinkSlow)) ? HIGH : LOW);

  bool piezo = false;
  if (redLevel) {
    piezo = (now % 300) < 200;
  } else if (smokeActive == 1) {
    unsigned long p = now % 1500;
    piezo = p < 250 || (p >= 400 && p < 650);
  } else if (heatActive == 1 && HEAT_WARN_BEEP) {
    piezo = (now % 1500) < 500;
  }
  digitalWrite(PIN_PIEZO, piezo ? HIGH : LOW);

  setAD16(redLevel);

  if ((lcdNeedsInit && now - relayChangedAt >= 100) || now - lastLcdInit >= LCD_REFRESH_MS) {
    lcdNeedsInit = false;
    startLcd();
    lastLcd = 0;
  }
  if (now - lastLcd >= 500) {
    lastLcd = now;
    char line[17], tbuf[8];

    const char *smokeWord = !warmedUp ? "" : (
                            smoke >= SMOKE_ALARM ? "DANGER" : (smoke >= SMOKE_WARN ? "HIGH" : "Normal"));
    byte page = (now / 3000) % 4;
    if (page == 0) {
      if (isnan(temperature)) strcpy(tbuf, "--.-"); else dtostrf(temperature, 4, 1, tbuf);
      snprintf(line, sizeof(line), "Temp: %s C", tbuf);
    } else if (page == 1) {
      if (isnan(humidity)) strcpy(tbuf, "--"); else dtostrf(humidity, 2, 0, tbuf);
      snprintf(line, sizeof(line), "Humidity: %s %%", tbuf);
    } else if (page == 2) {
      snprintf(line, sizeof(line), "Smoke:%d %s", smoke, smokeWord);
    } else {
      snprintf(line, sizeof(line), "Flame: %s", flameNow ? "DETECTED" : "None");
    }
    lcdRow(0, line);

    bool blinkText = (now / 1000) % 2;
    bool promptReset = allNormalSince != 0 && now - allNormalSince >= RESET_PROMPT_MS;
    if (fireAlarm) {
      if (flameNow)          lcdRow(1, "FIRE! FLAME");
      else if (promptReset)  lcdRow(1, blinkText ? "  PRESS RESET" : "");
      else                   lcdRow(1, "FIRE ALARM");
    } else if (resetShownAt != 0 && now - resetShownAt < 5000) {
      snprintf(line, sizeof(line), "Reset: %s", resetSource);
      lcdRow(1, line);
    } else if (flameSince != 0) {
      unsigned long left = (FLAME_CONFIRM_MS - min(now - flameSince, FLAME_CONFIRM_MS) + 999) / 1000;
      snprintf(line, sizeof(line), "Checking fire %lus", left);
      lcdRow(1, line);
    } else if (heatActive == 2)                   lcdRow(1, "HEAT ALARM 40C");
    else if (smokeActive == 2)                    lcdRow(1, "SMOKE ALARM");
    else if (heatActive == 1 && smokeActive == 1) lcdRow(1, "HEAT + SMOKE");
    else if (heatActive == 1)                     lcdRow(1, "HEAT WARN 35C");
    else if (smokeActive == 1)                    lcdRow(1, "SMOKE WARNING");
    else if (buttonStuck)                         lcdRow(1, "Check button D8");
    else                                          lcdRow(1, "");
  }

  if (now - lastSend >= SEND_EVERY_MS) {
    lastSend = now;
    const char *state = fireAlarm ? "FIRE" :
                        heatActive == 2 ? "HEAT_ALARM" :
                        smokeActive == 2 ? "SMOKE_ALARM" :
                        heatActive == 1 ? "HEAT_WARN" :
                        smokeActive == 1 ? "SMOKE_WARN" : "NORMAL";
    String line = "S,";
    line += isnan(temperature) ? String("") : String(temperature, 1); line += ",";
    line += isnan(humidity) ? String("") : String(humidity, 1);       line += ",";
    line += smoke;                     line += ",";
    line += flameNow ? 1 : 0;          line += ",";
    line += anyActive ? 1 : 0;         line += ",";
    line += pumpOn ? 1 : 0;            line += ",";
    line += state;
    esp.println(line);

    Serial.print(F("Temp: "));
    if (isnan(temperature)) Serial.print(F("--")); else Serial.print(temperature, 1);
    Serial.print(F(" C | Humidity: "));
    if (isnan(humidity)) Serial.print(F("--")); else Serial.print(humidity, 0);
    Serial.print(F(" % | Smoke: "));
    Serial.print(smoke);
    Serial.print(!warmedUp ? F(" (warming up)") : (smoke >= SMOKE_ALARM ? F(" (DANGER)") : (smoke >= SMOKE_WARN ? F(" (high)") : F(" (normal)"))));
    Serial.print(F(" | Flame: "));
    Serial.print(flameNow ? F("DETECTED") : F("none"));
    Serial.print(F(" | Status: "));
    Serial.println(state);
  }
}
