/*
  Fire Detection and Alarm System - NodeMCU ESP8266 Wi-Fi Bridge
  Board: NodeMCU 1.0 (ESP-12E Module)

  What it does
  - Receives lines from the Uno on D6 (RX) and sends commands back on D5 (TX) at 9600 baud
  - "S,temp,hum,smoke,flame,alarm,pump,state" -> POST to INGEST_URL every ~2 s
  - "E,RESET,BUTTON" -> POST reset=1 to INGEST_URL
  - Reads JSON response from ingest.php; if "command":"RESET", sends "RESET" to Uno

  Wiring
  - NodeMCU D6 (RX) <- 1k/2k divider <- Uno D11
  - NodeMCU D5 (TX) ------------------> Uno D12
  - NodeMCU VIN -> 5V rail, G -> common GND rail
*/

#include <ESP8266WiFi.h>
#include <ESP8266HTTPClient.h>
#include <WiFiClient.h>
#include <SoftwareSerial.h>

// ---------------- Configuration ----------------
const char* WIFI_SSID   = "GOJO";
const char* WIFI_PASS   = "123456789";
const char* INGEST_URL  = "http://10.230.111.202/fire_alarm_cms/api/ingest.php";
const char* DEVICE_CODE = "ARD-NODE-01";
// -----------------------------------------------

SoftwareSerial uno(D6, D5);  // RX, TX

String rxLine;
unsigned long lastWifiTry = 0;

void connectWifi() {
  if (WiFi.status() == WL_CONNECTED) return;
  if (millis() - lastWifiTry < 10000 && lastWifiTry != 0) return;
  lastWifiTry = millis();

  Serial.print("Connecting to Wi-Fi ");
  Serial.println(WIFI_SSID);

  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASS);

  unsigned long start = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - start < 8000) {
    delay(250);
    Serial.print(".");
  }
  Serial.println();

  if (WiFi.status() == WL_CONNECTED) {
    Serial.print("Connected, IP: ");
    Serial.println(WiFi.localIP());
  } else {
    Serial.println("Wi-Fi not connected yet, will retry.");
  }
}

String urlEncode(const String &s) {
  String out;
  const char *hex = "0123456789ABCDEF";
  for (unsigned int i = 0; i < s.length(); i++) {
    char c = s[i];
    if (isalnum(c) || c == '-' || c == '_' || c == '.') {
      out += c;
    } else {
      out += '%';
      out += hex[(c >> 4) & 0xF];
      out += hex[c & 0xF];
    }
  }
  return out;
}

bool postIngest(const String &body, bool forwardResetCommand) {
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("POST ingest.php skipped (Wi-Fi disconnected)");
    return false;
  }

  WiFiClient client;
  HTTPClient http;
  http.setTimeout(3000);

  if (!http.begin(client, INGEST_URL)) {
    Serial.println("HTTP begin failed");
    return false;
  }

  http.addHeader("Content-Type", "application/x-www-form-urlencoded");
  int code = http.POST(body);
  Serial.printf("POST ingest.php -> %d\n", code);

  if (code == 200) {
    String resp = http.getString();
    if (forwardResetCommand &&
        (resp.indexOf("\"command\":\"RESET\"") >= 0 ||
         resp.indexOf("\"command\": \"RESET\"") >= 0)) {
      Serial.println("CMS asked for RESET");
      uno.println("RESET");
    }
  }

  http.end();
  return code > 0 && code < 400;
}

int splitCsv(const String &line, String parts[], int maxParts) {
  int count = 0;
  int start = 0;
  for (unsigned int i = 0; i <= line.length() && count < maxParts; i++) {
    if (i == line.length() || line[i] == ',') {
      parts[count++] = line.substring(start, i);
      start = i + 1;
    }
  }
  return count;
}

void handleLine(const String &line) {
  Serial.println("From Uno: " + line);

  String p[8];
  int n = splitCsv(line, p, 8);
  if (n == 0) return;

  if (p[0] == "S" && n >= 8) {
    // Format from Uno: S,temperature,humidity,smoke,flame,alarm,pump,state
    String body = "device_code=" + urlEncode(DEVICE_CODE) +
                  "&temperature=" + urlEncode(p[1]) +
                  "&humidity=" + urlEncode(p[2]) +
                  "&smoke=" + urlEncode(p[3]) +
                  "&flame=" + urlEncode(p[4]) +
                  "&alarm=" + urlEncode(p[5]) +
                  "&state=" + urlEncode(p[7]);
    postIngest(body, true);
  } else if (p[0] == "E" && n >= 3 && p[1] == "RESET" && p[2] == "BUTTON") {
    String body = "device_code=" + urlEncode(DEVICE_CODE) + "&reset=1";
    postIngest(body, false);
  }
}

void setup() {
  Serial.begin(115200);
  uno.begin(9600);
  delay(200);

  Serial.println();
  Serial.println("NodeMCU Fire Alarm CMS bridge starting");
  connectWifi();
}

void loop() {
  connectWifi();

  while (uno.available()) {
    char c = uno.read();
    if (c == '\n') {
      rxLine.trim();
      if (rxLine.length() > 0) {
        handleLine(rxLine);
      }
      rxLine = "";
    } else if (c != '\r' && rxLine.length() < 160) {
      rxLine += c;
    }
  }
}
