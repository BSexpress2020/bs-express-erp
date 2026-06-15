/// <reference path="../pb_data/types.d.ts" />
migrate((app) => {
  const collection = app.findCollectionByNameOrId("pbc_2749573866")

  // add field
  collection.fields.addAt(3, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text2063623452",
    "max": 0,
    "min": 0,
    "name": "status",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(4, new Field({
    "help": "",
    "hidden": false,
    "id": "number2259112358",
    "max": null,
    "min": null,
    "name": "totalShipments",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(5, new Field({
    "help": "",
    "hidden": false,
    "id": "number1088265066",
    "max": null,
    "min": null,
    "name": "totalImportBatches",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(6, new Field({
    "help": "",
    "hidden": false,
    "id": "number1958148024",
    "max": null,
    "min": null,
    "name": "totalSummaries",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(7, new Field({
    "help": "",
    "hidden": false,
    "id": "number2731006321",
    "max": null,
    "min": null,
    "name": "estimatedSizeMb",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(8, new Field({
    "help": "",
    "hidden": false,
    "id": "number4221579554",
    "max": null,
    "min": null,
    "name": "warningLimitRows",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(9, new Field({
    "help": "",
    "hidden": false,
    "id": "number1338326127",
    "max": null,
    "min": null,
    "name": "criticalLimitRows",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(10, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text2908202876",
    "max": 0,
    "min": 0,
    "name": "healthStatus",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(11, new Field({
    "help": "",
    "hidden": false,
    "id": "date3175243278",
    "max": "",
    "min": "",
    "name": "updatedAt",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "date"
  }))

  // add field
  collection.fields.addAt(12, new Field({
    "help": "",
    "hidden": false,
    "id": "date2196308573",
    "max": "",
    "min": "",
    "name": "latestBackupAt",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "date"
  }))

  return app.save(collection)
}, (app) => {
  const collection = app.findCollectionByNameOrId("pbc_2749573866")

  // remove field
  collection.fields.removeById("text2063623452")

  // remove field
  collection.fields.removeById("number2259112358")

  // remove field
  collection.fields.removeById("number1088265066")

  // remove field
  collection.fields.removeById("number1958148024")

  // remove field
  collection.fields.removeById("number2731006321")

  // remove field
  collection.fields.removeById("number4221579554")

  // remove field
  collection.fields.removeById("number1338326127")

  // remove field
  collection.fields.removeById("text2908202876")

  // remove field
  collection.fields.removeById("date3175243278")

  // remove field
  collection.fields.removeById("date2196308573")

  return app.save(collection)
})
