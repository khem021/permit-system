"""Filipino name and trade-name vocabulary used by the generator.

Surnames are drawn from the Spanish-derived stock in common Philippine use
(the Catalogo alfabetico de apellidos legacy); given names reflect common
Philippine usage across generations. No real person is represented: names are
recombined at random, which is what keeps the dataset synthetic.
"""

SURNAMES = """Abad Abalos Abella Acosta Adriano Agustin Aguilar Alcantara
Almeda Alvarez Amante Amores Andrada Angeles Antonio Aquino Aranas Arcega
Arellano Atienza Bacani Balagtas Balderas Baltazar Banzon Barbosa Barredo
Basa Bautista Belen Beltran Benitez Bernal Bernardo Blanco Borja Brillantes
Buenaventura Burgos Cabral Cabrera Cadiz Caparas Carlos Carpio Castillo
Castro Catacutan Cayetano Celestino Chavez Cordero Corpuz Cortez Cruz Dagdag
Dalisay Dandan David Dayao Diaz Dimaculangan Dizon
Domingo Duran Enriquez Escalona Esguerra Espiritu Estrada Eusebio Fajardo
Falcon Feliciano Fernandez Ferrer Flores Francisco Fuentes Gabriel Galang
Gamboa Garcia Gaspar Gatchalian Geronimo Gomez Gonzales Gregorio Guerrero
Gutierrez Hernandez Hidalgo Ignacio Inocencio Isidro Jacinto Javier Jimenez
Jose Labrador Lacson Lagman Landicho Lapid Lazaro Legaspi Leonardo Lim
Liwanag Lopez Lozada Luna Macapagal Magno Magsaysay Malabanan Mallari Manalo
Mangahas Maranan Marasigan Marcelo Mariano Marquez Martinez Masangkay Matias
Medina Melendres Mendoza Mercado Mijares Miranda Molina Montano Montemayor
Morales Navarro Nicolas Ocampo Olivares Ortega Pacheco Padilla Palma Pangilinan
Paras Pascual Pena Perez Plaza Quijano Quinto Rafael Ramirez Ramos Reyes Rivera
Robles Rodriguez Romero Rosales Rubio Sabado Salazar Salvador Samson Sanchez
Sandoval Santiago Santos Sarmiento Serrano Sevilla Silvestre Simbulan Solis
Soriano Suarez Tabora Tamayo Tecson Tiongson Tolentino Torres Trinidad Tuazon
Umali Uy Valdez Valencia Vasquez Velasco Ventura Vergara Verzosa Vicente
Villanueva Villar Yabut Ylagan Zabala Zamora Zapanta""".split()

GIVEN_M = """Alex Alfredo Allan Angelo Antonio Ariel Armando Arnel Arturo
Benjamin Benjie Bernard Bienvenido Carlos Cesar Christian Christopher Conrado
Daniel Danilo Dave Dennis Diego Domingo Eduardo Edwin Efren Elmer Elpidio
Emmanuel Enrico Ernesto Erwin Ferdinand Francisco Gabriel Gerald Gilbert Glenn
Harold Henry Ian Ivan Jade James Jasper Jason Jayson Jeffrey Jericho Jerome
Jerry Jesus Joaquin Joel Joey John Jomar Jonathan Jordan Jose Joseph Joshua
Juan Julius Kenneth Kevin Larry Leonardo Lito Luis Manuel Mario Mark Marlon
Melvin Michael Nelson Noel Norberto Oliver Orlando Paulo Pedro Rafael Ramon
Randy Renato Rey Reynaldo Ricardo Rico Robert Roberto Rodel Rodrigo Roger
Rolando Romeo Ronald Ronnie Russel Samuel Sergio Sonny Teodoro Victor Vicente
Virgilio Wilfredo Willie Zaldy""".split()

GIVEN_F = """Abigail Aileen Aiza Alma Amelia Ana Analyn Andrea Angelica
Annabelle April Arlene Beatriz Bernadette Bianca Carla Carmen Catherine Cecilia
Celia Charlotte Charmaine Cherry Cindy Clarissa Claudia Concepcion Consuelo
Corazon Cristina Daisy Darlene Divina Dolores Editha Elena Elizabeth Emily
Erlinda Estrella Evangeline Fe Flordeliza Gemma Geraldine Gina Gloria Grace
Hazel Helen Imelda Irene Isabel Jane Janet Jasmine Jean Jennifer Jenny Jessa
Jessica Joan Jocelyn Josefina Josephine Joy Juliet Karen Kristine Leah Lerma
Liezl Lilia Lorna Lourdes Lucia Luisa Luzviminda Madelyn Maria Maricel Marilyn
Marissa Marites Mary Melanie Mercedes Merly Michelle Milagros Monica Myrna
Nancy Nenita Nerissa Nimfa Norma Olivia Pamela Patricia Perlita Rachel Regina
Rhea Rita Rosa Roselle Rosemarie Rowena Ruby Sharon Sheila Shirley Sofia Susan
Teresa Teresita Thelma Virginia Vilma Yolanda Zenaida""".split()

# Multi-word surnames, kept apart so whitespace splitting cannot break them.
# Dela Cruz is the single most common surname in the country, hence the repeats
# below: the list is sampled uniformly, so repetition is how frequency is set.
SURNAMES += (["Dela Cruz"] * 6 + ["Delos Reyes"] * 2 + ["Dela Rosa"] * 2
             + ["Delos Santos"] * 2 + ["De Guzman"] * 3 + ["De Leon"] * 3
             + ["San Juan"] + ["Del Rosario"] * 2 + ["Dela Pena"])

SUFFIXES = ["Jr.", "Sr.", "III", "II"]

# Trade-name nouns keyed by PSIC class, so the name matches the line of business.
TRADE_NOUNS = {
    "0311": ["Fishing Ventures", "Fish Trading"],
    "0321": ["Aqua Farm", "Fishpond Ventures"],
    "0146": ["Piggery", "Livestock Farm"],
    "0812": ["Aggregates", "Sand and Gravel"],
    "1020": ["Fish Processing", "Seafoods Processing"],
    "1061": ["Rice Mill", "Corn Mill"],
    "1071": ["Bakeshop", "Bakery", "Panaderia"],
    "1079": ["Food Products", "Food Manufacturing"],
    "1104": ["Water Refilling Station", "Purified Water Station"],
    "1410": ["Tailoring Shop", "Garments"],
    "1610": ["Sawmill", "Lumber"],
    "1811": ["Printing Press", "Printing Services"],
    "2220": ["Plastic Products", "Plastics Manufacturing"],
    "2395": ["Hollow Blocks Factory", "Concrete Products"],
    "2511": ["Welding Shop", "Steel Works"],
    "3311": ["Machine Shop", "Repair Shop"],
    "3811": ["Waste Services", "Hauling Services"],
    "4100": ["Construction", "Builders"],
    "4290": ["Engineering Works", "Infrastructure Builders"],
    "4321": ["Electrical Services", "Electrical Works"],
    "4330": ["Interior Works", "Finishing Works"],
    "4510": ["Motors", "Car Sales"],
    "4520": ["Auto Repair Shop", "Car Care Center"],
    "4530": ["Auto Supply", "Motor Parts"],
    "4540": ["Motorcycle Parts and Services", "Motor Center"],
    "4620": ["Agri Trading", "Copra Trading"],
    "4630": ["Food Trading", "Grocery Distribution"],
    "4653": ["Agri Machinery Supply", "Farm Equipment Supply"],
    "4663": ["Construction Supply", "Hardware and Construction Supply"],
    "4690": ["Trading", "Enterprises"],
    "4711": ["Sari-Sari Store", "General Merchandise", "Store"],
    "4719": ["General Merchandise", "Variety Store"],
    "4721": ["Meat Shop", "Fruit Stand", "Rice Dealer"],
    "4730": ["Gasoline Station", "Fuel Station"],
    "4741": ["Computer Shop", "Cellphone and Gadget Shop"],
    "4751": ["Textile Shop", "Fabric Center"],
    "4759": ["Furniture Shop", "Home Center"],
    "4771": ["Apparel Shop", "RTW Boutique"],
    "4772": ["Pharmacy", "Drugstore"],
    "4773": ["School and Office Supply", "Gift Shop"],
    "4781": ["Market Stall", "Public Market Stall"],
    "4921": ["Transport Services", "Jeepney Operator"],
    "4922": ["Van Rental and Transport", "Shuttle Services"],
    "4923": ["Trucking Services", "Hauling and Trucking"],
    "5210": ["Warehouse", "Storage Services"],
    "5320": ["Courier Services", "Cargo Forwarder"],
    "5510": ["Lodge", "Inn", "Pension House"],
    "5590": ["Transient House", "Dormitory"],
    "5610": ["Restaurant", "Eatery", "Carinderia", "Grill and Restaurant"],
    "5621": ["Catering Services", "Food Catering"],
    "5630": ["Videoke Bar", "Restobar", "Beer Garden"],
    "6110": ["Communications", "Telecom Services"],
    "6201": ["Software Services", "IT Solutions"],
    "6209": ["Internet Cafe", "Computer Services"],
    "6419": ["Financing", "Credit Services"],
    "6492": ["Lending Investor", "Pawnshop"],
    "6619": ["Insurance Agency", "Remittance Center"],
    "6810": ["Realty", "Apartment Rental"],
    "6820": ["Realty Brokerage", "Property Services"],
    "6910": ["Law Office", "Legal Services"],
    "6920": ["Accounting Services", "Bookkeeping Services"],
    "7020": ["Management Consultancy", "Business Consultancy"],
    "7110": ["Engineering Consultancy", "Design Studio"],
    "7500": ["Veterinary Clinic", "Animal Clinic"],
    "7710": ["Car Rental", "Vehicle Rental"],
    "7730": ["Equipment Rental", "Heavy Equipment Rental"],
    "7810": ["Manpower Services", "Employment Agency"],
    "7911": ["Travel and Tours", "Tours and Transport"],
    "8010": ["Security Agency", "Security Services"],
    "8211": ["Business Services", "Office Services"],
    "8510": ["Learning Center", "Montessori"],
    "8530": ["College", "Institute"],
    "8550": ["Review Center", "Tutorial Center"],
    "8610": ["Hospital", "Medical Center"],
    "8620": ["Dental Clinic", "Medical Clinic"],
    "8690": ["Diagnostic Center", "Clinical Laboratory"],
    "9200": ["Bingo Outlet", "Lotto Outlet", "Gaming Center"],
    "9311": ["Sports Center", "Fitness Gym"],
    "9329": ["Amusement Center", "Recreation Center"],
    "9529": ["Repair Shop", "Appliance Repair"],
    "9601": ["Laundry Shop", "Laundromat"],
    "9602": ["Beauty Salon", "Barbershop", "Salon and Spa"],
    "9609": ["Wellness Spa", "Massage and Wellness"],
}
DEFAULT_NOUNS = ["Enterprises", "Trading", "Services"]

CORP_SUFFIX = ["Inc.", "Corporation", "Co."]
PARTNERSHIP_SUFFIX = ["and Sons", "and Partners", "and Associates"]
_STREETS = """Rizal Bonifacio Mabini Burgos Luna Magsaysay Osmena Quezon Roxas
Aguinaldo Del Pilar Lapu-Lapu Narra Acacia Mahogany Molave Sampaguita Gumamela
Ilang-Ilang Camia Dahlia Everlasting Maharlika Pag-asa Masagana Bayanihan
Kalayaan Katipunan San Jose San Pedro Sta. Cruz Santo Nino Washington
Montilla Capitol Agusan Nasipit Libertad Bancasi Baan Ampayon"""
STREET_WORDS = _STREETS.split()
STREET_KIND = ["Street", "St.", "Avenue", "Ave.", "Road", "Extension", "Purok"]
