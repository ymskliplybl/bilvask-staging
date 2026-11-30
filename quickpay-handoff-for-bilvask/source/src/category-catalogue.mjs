// Read-only reference snapshot from Jobscraping src/mapping/categories.ts, 2026-10-29.
// Legacy IDs are retained for the future independent scraper receiver.
export const categoryCatalogue = [
  {
    "legacyId": 37,
    "name": "Burðardygd, Fylgisskylda, ESG"
  },
  {
    "legacyId": 13,
    "name": "Byggivirksemi og Verkfrøði"
  },
  {
    "legacyId": 18,
    "name": "Dagrøkt og Námsfrøði"
  },
  {
    "legacyId": 14,
    "name": "Ferðavinna, Matframleiðlsa og Restratión"
  },
  {
    "legacyId": 10,
    "name": "Fíggjarstovnur og Tryggingar"
  },
  {
    "legacyId": 15,
    "name": "Goymsla Framleiðsla og Logistikkur"
  },
  {
    "legacyId": 8,
    "name": "Handil og Heilsøla"
  },
  {
    "legacyId": 17,
    "name": "Heilsu- og Almannaverk"
  },
  {
    "legacyId": 19,
    "name": "Heilsurøkt og Eldrarøkt"
  },
  {
    "legacyId": 21,
    "name": "Kropsrøkt, Vakurleiki og Ítróttur"
  },
  {
    "legacyId": 22,
    "name": "KT: Menning, Trygd, Net.."
  },
  {
    "legacyId": 9,
    "name": "Kundarøkt og Søla"
  },
  {
    "legacyId": 23,
    "name": "Lærupláss og Lestrarstarv"
  },
  {
    "legacyId": 34,
    "name": "Løgfrøði, fulltrú og málsviðger"
  },
  {
    "legacyId": 30,
    "name": "Maskin- Teknik- og Mekanik v.m."
  },
  {
    "legacyId": 1,
    "name": "Øll Størv"
  },
  {
    "legacyId": 24,
    "name": "Reingerð, Trygd og Sertænastur"
  },
  {
    "legacyId": 25,
    "name": "Sálarfrøði, Sosialráðgeving og Samfelag"
  },
  {
    "legacyId": 7,
    "name": "Samskifti, Miðlar og Marknaðarføring"
  },
  {
    "legacyId": 16,
    "name": "Samskipan, HR og Leiðsla"
  },
  {
    "legacyId": 12,
    "name": "Sjóvinna, Orka og Flogvinna"
  },
  {
    "legacyId": 20,
    "name": "Sjúkrarøkt og Sjúkraflutningur"
  },
  {
    "legacyId": 26,
    "name": "Skipasmiður og smiður"
  },
  {
    "legacyId": 27,
    "name": "Skrivstova, Roknskapur, Fyriskipan"
  },
  {
    "legacyId": 33,
    "name": "Tænasta og flutningur"
  },
  {
    "legacyId": 32,
    "name": "Undirvísing, Miðnám og Mentan"
  },
  {
    "legacyId": 29,
    "name": "Visind, Umhvørvi og Gransking"
  }
];

export const legacyCategoryNames={'KT og tøkni':22,'Heilsu- og almannaverk':17,'Undirvísing og námsfrøði':32,'Handil og kundatænasta':9,'Samskipan, HR og leiðsla':16,'Byggivirksemi og verkfrøði':13,'Skrivstova og roknskapur':27,'Sjóvinna og orka':12,'Ferðavinna og matgerð':14,'Samskifti og marknaðarføring':7};
export function canonicalCategory(name){const id=legacyCategoryNames[name];return id?categoryCatalogue.find(term=>term.legacyId===id).name:name;}
