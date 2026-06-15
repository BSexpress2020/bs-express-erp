/// <reference path="../pb_data/types.d.ts" />
migrate((app) => {
  const collection = app.findCollectionByNameOrId("pbc_4030889036")

  // add field
  collection.fields.addAt(59, new Field({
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
  collection.fields.addAt(60, new Field({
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
  collection.fields.addAt(61, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text4265918775",
    "max": 0,
    "min": 0,
    "name": "branchCode",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(62, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text1971421554",
    "max": 0,
    "min": 0,
    "name": "mappedBranchCode",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(63, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text2440862058",
    "max": 0,
    "min": 0,
    "name": "reportType",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(64, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text2780151725",
    "max": 0,
    "min": 0,
    "name": "customerGroup",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(65, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text1301385976",
    "max": 0,
    "min": 0,
    "name": "supervisor",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(66, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text2332492071",
    "max": 0,
    "min": 0,
    "name": "forwardedFromWarehouse",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(67, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text886327421",
    "max": 0,
    "min": 0,
    "name": "commissionBranchCode",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(68, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text467822998",
    "max": 0,
    "min": 0,
    "name": "deliveryLine",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(69, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text3303056927",
    "max": 0,
    "min": 0,
    "name": "team",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(70, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text2816514793",
    "max": 0,
    "min": 0,
    "name": "commissionRateRaw",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(71, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text3616816488",
    "max": 0,
    "min": 0,
    "name": "area",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(72, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text4082587985",
    "max": 0,
    "min": 0,
    "name": "areaType",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(73, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text20966642",
    "max": 0,
    "min": 0,
    "name": "accountingTeam",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(74, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text4251627402",
    "max": 0,
    "min": 0,
    "name": "bsBookingReferrer",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(75, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text4168049527",
    "max": 0,
    "min": 0,
    "name": "provinceGroup",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(76, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text3497959979",
    "max": 0,
    "min": 0,
    "name": "serviceProvider",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(77, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text1232890581",
    "max": 0,
    "min": 0,
    "name": "toProvince",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(78, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text3135071874",
    "max": 0,
    "min": 0,
    "name": "receiverProvince",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(79, new Field({
    "help": "",
    "hidden": false,
    "id": "number1661753162",
    "max": null,
    "min": null,
    "name": "commissionRatePercent",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(80, new Field({
    "help": "",
    "hidden": false,
    "id": "number195599183",
    "max": null,
    "min": null,
    "name": "commissionRate9",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(81, new Field({
    "help": "",
    "hidden": false,
    "id": "number2616246086",
    "max": null,
    "min": null,
    "name": "commissionRate68",
    "onlyInt": false,
    "presentable": false,
    "required": false,
    "system": false,
    "type": "number"
  }))

  // add field
  collection.fields.addAt(82, new Field({
    "help": "",
    "hidden": false,
    "id": "date990006798",
    "max": "",
    "min": "",
    "name": "commissionProcessedAt",
    "presentable": false,
    "required": false,
    "system": false,
    "type": "date"
  }))

  // add field
  collection.fields.addAt(83, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text2567622872",
    "max": 0,
    "min": 0,
    "name": "orderDateKey",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  // add field
  collection.fields.addAt(84, new Field({
    "autogeneratePattern": "",
    "help": "",
    "hidden": false,
    "id": "text1495924642",
    "max": 0,
    "min": 0,
    "name": "createdDateKey",
    "pattern": "",
    "presentable": false,
    "primaryKey": false,
    "required": false,
    "system": false,
    "type": "text"
  }))

  return app.save(collection)
}, (app) => {
  const collection = app.findCollectionByNameOrId("pbc_4030889036")

  // remove field
  collection.fields.removeById("text2504933875")

  // remove field
  collection.fields.removeById("text3663107596")

  // remove field
  collection.fields.removeById("text4265918775")

  // remove field
  collection.fields.removeById("text1971421554")

  // remove field
  collection.fields.removeById("text2440862058")

  // remove field
  collection.fields.removeById("text2780151725")

  // remove field
  collection.fields.removeById("text1301385976")

  // remove field
  collection.fields.removeById("text2332492071")

  // remove field
  collection.fields.removeById("text886327421")

  // remove field
  collection.fields.removeById("text467822998")

  // remove field
  collection.fields.removeById("text3303056927")

  // remove field
  collection.fields.removeById("text2816514793")

  // remove field
  collection.fields.removeById("text3616816488")

  // remove field
  collection.fields.removeById("text4082587985")

  // remove field
  collection.fields.removeById("text20966642")

  // remove field
  collection.fields.removeById("text4251627402")

  // remove field
  collection.fields.removeById("text4168049527")

  // remove field
  collection.fields.removeById("text3497959979")

  // remove field
  collection.fields.removeById("text1232890581")

  // remove field
  collection.fields.removeById("text3135071874")

  // remove field
  collection.fields.removeById("number1661753162")

  // remove field
  collection.fields.removeById("number195599183")

  // remove field
  collection.fields.removeById("number2616246086")

  // remove field
  collection.fields.removeById("date990006798")

  // remove field
  collection.fields.removeById("text2567622872")

  // remove field
  collection.fields.removeById("text1495924642")

  return app.save(collection)
})
