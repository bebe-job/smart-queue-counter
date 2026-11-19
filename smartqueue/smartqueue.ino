
#include <Arduino.h>
#include <WiFi.h>
#include <WiFiManager.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>
#include <Preferences.h>
#include "config.h"

constexpr unsigned long DEBOUNCE_MS = 50;
constexpr unsigned long RECONNECT_MS = 10000;
constexpr unsigned long PORTAL_TIMEOUT_SEC = 180;

WiFiManager wm;
Preferences preferences;

// Editable backend URL, saved in ESP32 memory
char apiUrl[160] = "";

int lastReading = LOW;
unsigned long lastChangeTime = 0;
unsigned long lastReconnectTime = 0;
bool readyForPress = false;
bool wasConnected = false;

void beep(unsigned int count) {
  if (!BUZZER_ENABLED) return;

  const int on = BUZZER_ACTIVE_LOW ? LOW : HIGH;
  const int off = BUZZER_ACTIVE_LOW ? HIGH : LOW;

  for (unsigned int i = 0; i < count; ++i) {
    digitalWrite(BUZZER_PIN, on);
    delay(150);
    digitalWrite(BUZZER_PIN, off);
    if (i + 1 < count) delay(150);
  }
}

void requestTicket() {
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("Offline: ticket not requested.");
    beep(3);
    return;
  }

  WiFiClient client;
  HTTPClient http;

  http.setConnectTimeout(3000);
  http.setTimeout(5000);

  if (!http.begin(client, apiUrl)) {
    Serial.println("Cannot open API URL.");
    beep(3);
    return;
  }

  http.addHeader(
    "Content-Type",
    "application/x-www-form-urlencoded"
  );

  Serial.println("Requesting ticket...");
  Serial.print("API URL: ");
  Serial.println(apiUrl);

  const int code = http.POST("action=new_ticket");
  const String body =
    code > 0 ? http.getString() : String();

  http.end();

  JsonDocument response;
  const DeserializationError error =
    deserializeJson(response, body);

  if (code == 409 && !error &&
      response["status"] == "paused") {
    Serial.println("Queue paused by admin.");
    beep(2);
    return;
  }

  if (code == 200 && !error &&
      response["status"] == "success" &&
      response["queue_number"].is<unsigned long>() &&
      response["queue_number"].as<unsigned long>() > 0) {

    Serial.printf(
      "Your queue number: %03lu\n",
      response["queue_number"].as<unsigned long>()
    );

    beep(1);
    return;
  }

  Serial.printf(
    "Ticket unconfirmed (HTTP %d).\n",
    code
  );

  Serial.println(
    "Check website before pressing again."
  );

  beep(3);
}

void setup() {
  Serial.begin(115200);
  delay(500);

  // Button with external pulldown resistor
  pinMode(BUTTON_PIN, INPUT);

  if (BUZZER_ENABLED) {
    digitalWrite(
      BUZZER_PIN,
      BUZZER_ACTIVE_LOW ? HIGH : LOW
    );
    pinMode(BUZZER_PIN, OUTPUT);
  }

  lastReading = digitalRead(BUTTON_PIN);
  lastChangeTime = millis();

  // Load saved backend URL
  preferences.begin("smartqueue", false);

preferences.putString("api_url", API_URL);
String savedUrl = API_URL;

  savedUrl.toCharArray(apiUrl, sizeof(apiUrl));

  // Configure WiFiManager
  WiFi.mode(WIFI_STA);
  wm.setConfigPortalTimeout(PORTAL_TIMEOUT_SEC);
  wm.setConnectTimeout(15);

  WiFiManagerParameter apiParameter(
    "api",
    "Backend API URL",
    apiUrl,
    sizeof(apiUrl)
  );

  wm.addParameter(&apiParameter);

  Serial.println("Starting Smart Queue WiFiManager...");

  bool connected = wm.autoConnect(
    WIFI_AP_NAME,
    WIFI_AP_PASSWORD
  );

  // Save the URL entered in the portal
  String newUrl = String(apiParameter.getValue());
  newUrl.trim();

  if (newUrl.length() > 0 &&
      newUrl.startsWith("http://")) {
    newUrl.toCharArray(apiUrl, sizeof(apiUrl));
    preferences.putString("api_url", newUrl);
  }

  if (connected) {
    Serial.println("Wi-Fi connected!");
    Serial.print("ESP32 IP: ");
    Serial.println(WiFi.localIP());
  } else {
    Serial.println(
      "Wi-Fi not connected. Offline mode."
    );
  }

  Serial.print("Backend API: ");
  Serial.println(apiUrl);

  wasConnected = WiFi.status() == WL_CONNECTED;
  lastReconnectTime = millis();

  // Require a fresh release before ticket creation
  readyForPress = false;
  lastReading = digitalRead(BUTTON_PIN);
  lastChangeTime = millis();

  Serial.println("Smart Queue ready.");
}

void loop() {
  const unsigned long now = millis();
  const bool connected =
    WiFi.status() == WL_CONNECTED;

  if (connected != wasConnected) {
    wasConnected = connected;

    if (connected) {
      Serial.print("Wi-Fi connected. IP: ");
      Serial.println(WiFi.localIP());
    } else {
      Serial.println(
        "Wi-Fi disconnected. Reconnecting..."
      );
    }
  }

  if (!connected &&
      now - lastReconnectTime >= RECONNECT_MS) {
    lastReconnectTime = now;
    WiFi.reconnect();
  }

  const int reading = digitalRead(BUTTON_PIN);

  if (reading != lastReading) {
    lastReading = reading;
    lastChangeTime = now;
  }

  if (now - lastChangeTime >= DEBOUNCE_MS) {
    if (reading == LOW) {
      readyForPress = true;
    } else if (readyForPress) {
      readyForPress = false;
      requestTicket();

      lastReading = digitalRead(BUTTON_PIN);
      lastChangeTime = millis();
    }
  }

  delay(1);
}
