/// <reference path="../pb_data/types.d.ts" />
migrate((app) => {
  const collection = app.findCollectionByNameOrId("pbc_2802545067")

  // add field
  collection.fields.addAt(10, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text2504933875",
    "max": 0,
    "min": 0,
    "name": "mainBranch",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(11, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text3663107596",
    "max": 0,
    "min": 0,
    "name": "subBranch",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(12, new Field({
    "help": "",
    "hidden": false,
    "id": "bool4143053276",
    "name": "isDropPoint",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(13, new Field({
    "help": "",
    "hidden": false,
    "id": "bool105108604",
    "name": "isNetwork",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(14, new Field({
    "help": "",
    "hidden": false,
    "id": "bool1955622462",
    "name": "isCallin",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(15, new Field({
    "help": "",
    "hidden": false,
    "id": "bool1226244690",
    "name": "isSaleDriver",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(16, new Field({
    "help": "",
    "hidden": false,
    "id": "bool1599779888",
    "name": "isOnline",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(17, new Field({
    "help": "",
    "hidden": false,
    "id": "bool1576765303",
    "name": "isRcPickup",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(18, new Field({
    "help": "",
    "hidden": false,
    "id": "bool4268509674",
    "name": "isFullTruckLoad",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(19, new Field({
    "help": "",
    "hidden": false,
    "id": "bool397558546",
    "name": "isEcommerce",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(20, new Field({
    "help": "",
    "hidden": false,
    "id": "bool166875284",
    "name": "is360Truck",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(21, new Field({
    "help": "",
    "hidden": false,
    "id": "bool2019488135",
    "name": "isMainRevenue",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "bool"
  }))

  // add field
  collection.fields.addAt(22, new Field({
    "help": "",
    "hidden": false,
    "id": "number2245608546",
    "max": null,
    "min": null,
    "name": "count",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(23, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text2011879678",
    "max": 0,
    "min": 0,
    "name": "sampleTrackingNo",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(24, new Field({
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
  collection.fields.addAt(25, new Field({
    "help": "",
    "hidden": false,
    "id": "date1925370682",
    "max": "",
    "min": "",
    "name": "lastSeenAt",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "date"
  }))

  return app.save(collection)
}, (app) => {
  const collection = app.findCollectionByNameOrId("pbc_2802545067")

  // remove field
  collection.fields.removeById("text2504933875")

  // remove field
  collection.fields.removeById("text3663107596")

  // remove field
  collection.fields.removeById("bool4143053276")

  // remove field
  collection.fields.removeById("bool105108604")

  // remove field
  collection.fields.removeById("bool1955622462")

  // remove field
  collection.fields.removeById("bool1226244690")

  // remove field
  collection.fields.removeById("bool1599779888")

  // remove field
  collection.fields.removeById("bool1576765303")

  // remove field
  collection.fields.removeById("bool4268509674")

  // remove field
  collection.fields.removeById("bool397558546")

  // remove field
  collection.fields.removeById("bool166875284")

  // remove field
  collection.fields.removeById("bool2019488135")

  // remove field
  collection.fields.removeById("number2245608546")

  // remove field
  collection.fields.removeById("text2011879678")

  // remove field
  collection.fields.removeById("text2063623452")

  // remove field
  collection.fields.removeById("date1925370682")

  return app.save(collection)
})
